<?php

namespace App\Actions\Schedules;

use App\Actions\Appointments\CancelSessionAppointments;
use App\Actions\Appointments\EnsureNoOverlappingAppointment;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use App\Notifications\SessionChanged;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveSession
{
    public function __construct(
        private readonly EnsureNoOverlappingAppointment $ensureNoOverlappingAppointment,
        private readonly EnsureNoOverlappingDoctorSession $ensureNoOverlappingDoctorSession,
        private readonly CancelSessionAppointments $cancelSessionAppointments,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(?AppointmentSession $session, array $attributes, User $actor): AppointmentSession
    {
        // Identitas dokter tidak dapat diubah; baca sebelum transaksi agar snapshot tidak terbentuk sebelum menunggu kunci.
        $doctorId = $session === null ? $attributes['doctor_id'] : AppointmentSession::query()->whereKey($session->id)->firstOrFail()->doctor_id;
        // D-633, D-645: pasien sesi yang akan digeser atau dibatalkan dibaca di luar transaksi (alasan di `EnsureNoOverlappingAppointment::patientIdsOfSession`).
        $patientIds = $session !== null && (Arr::hasAny($attributes, ['date', 'start_time', 'end_time']) || $this->requestsCancellation($attributes))
            ? $this->ensureNoOverlappingAppointment->patientIdsOfSession($session) : [];
        try {
            return DB::transaction(function () use ($session, $attributes, $actor, $doctorId, $patientIds): AppointmentSession {
                $current = $this->lockSession($session, $attributes, $doctorId, $patientIds);
                $this->authorizeSession($current, $actor);
                $before = $current->exists ? $this->snapshot($current) : null;
                $this->ensureUnfinished($current);
                $this->fillSession($current, $attributes);
                $this->validateMutation($current);
                if ($current->exists && ! $current->isDirty()) {
                    return $current;
                }

                $isCancelling = $this->isCancelling($current);
                // D-645: jam sebelum perubahan, karena itu yang dikenal pasien bila jam dan status diubah dalam satu simpanan.
                $affectedAppointments = $isCancelling
                    ? $this->cancelSessionAppointments->handle($current, $actor, $current->getOriginal('starts_at'), $current->getOriginal('ends_at'))
                    : $this->affectedAppointments($current);
                $current->queue_version = $current->exists ? $current->queue_version + 1 : 0;
                $current->save();
                $this->recordSessionChange($current, $actor, $before, array_values($affectedAppointments
                    ->map(fn (Appointment $appointment): int => $appointment->id)->all()));

                if ($before !== null && ! $isCancelling) {
                    $this->notifyAffectedPatientsAfterCommit($current, $affectedAppointments, $before);
                }

                return $current;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['start_time' => trans('sessions.duplicate')]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $patientIds
     */
    private function lockSession(?AppointmentSession $session, array $attributes, int $doctorId, array $patientIds): AppointmentSession
    {
        // D-100: dokter dikunci lebih dulu agar dua sesi manual berbeda tidak lolos pemeriksaan bentrok bersamaan.
        $doctor = Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
        $current = $session === null ? new AppointmentSession([
            'doctor_id' => $doctor->id, 'branch_id' => $attributes['branch_id'], 'practice_schedule_id' => null,
            'state' => SessionState::Open, 'queue_version' => 0, 'current_appointment_id' => null,
        ]) : AppointmentSession::query()->lockForUpdate()->findOrFail($session->id);
        // D-631/D-633: baris pasien dikunci sesudah dokter dan sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
        $this->ensureNoOverlappingAppointment->lockPatients($patientIds);
        $current->setRelation('doctor', $doctor);
        $current->setRelation('branch', Branch::query()->findOrFail($current->branch_id));

        return $current;
    }

    private function authorizeSession(AppointmentSession $session, User $actor): void
    {
        if ($session->exists) {
            Gate::forUser($actor)->authorize('update', $session);

            return;
        }

        Gate::forUser($actor)->authorize('create', [AppointmentSession::class, $session->doctor, $session->branch]);
    }

    private function ensureUnfinished(AppointmentSession $session): void
    {
        if ($session->exists && ClinicClock::isSessionFinished($session->ends_at)) {
            throw ValidationException::withMessages(['state' => trans('sessions.finished')]);
        }
    }

    /** @param array<string, mixed> $attributes */
    private function fillSession(AppointmentSession $session, array $attributes): void
    {
        $session->fill(Arr::only($attributes, ['capacity', 'state']));
        if ($session->exists && ! Arr::hasAny($attributes, ['date', 'start_time', 'end_time'])) {
            return;
        }

        $timezone = $session->branch->timezone;
        $start = $session->exists ? ClinicClock::toBranchTimezone($session->starts_at, $timezone) : null;
        $end = $session->exists ? ClinicClock::toBranchTimezone($session->ends_at, $timezone) : null;
        $date = $attributes['date'] ?? $start?->toDateString();
        $session->starts_at = ClinicClock::toUtc(CarbonImmutable::parse($date.' '.($attributes['start_time'] ?? $start?->format('H:i')), $timezone));
        $session->ends_at = ClinicClock::toUtc(CarbonImmutable::parse($date.' '.($attributes['end_time'] ?? $end?->format('H:i')), $timezone));
    }

    private function validateMutation(AppointmentSession $session): void
    {
        if ($session->ends_at->lessThanOrEqualTo($session->starts_at)) {
            throw ValidationException::withMessages(['end_time' => trans('sessions.end_time_after_start')]);
        }

        $this->validateTime($session);
        $this->validateCapacityAndBookings($session);
        if (! $session->exists || $session->isDirty(['starts_at', 'ends_at']) || $this->isReopening($session)) {
            $this->ensureNoConflict($session);
        }
        if ($session->exists && $session->state !== SessionState::Cancelled && $session->isDirty(['starts_at', 'ends_at'])) {
            $this->ensureNoOverlappingAppointment->handleSessionShift($session);
        }
    }

    private function validateTime(AppointmentSession $session): void
    {
        $isChangingTime = $session->isDirty(['starts_at', 'ends_at']);
        $isRunning = $session->exists && ClinicClock::isSessionRunning($session->getOriginal('starts_at'), $session->getOriginal('ends_at'));
        if ($isChangingTime && $isRunning) {
            throw ValidationException::withMessages(['start_time' => trans('sessions.started')]);
        }
        if ((! $session->exists || $isChangingTime) && $session->starts_at->lessThanOrEqualTo(now('UTC'))) {
            throw ValidationException::withMessages(['start_time' => trans('sessions.not_future')]);
        }
        if ($isRunning && $this->isCancelling($session)) {
            throw ValidationException::withMessages(['state' => trans('sessions.not_future')]);
        }
    }

    private function validateCapacityAndBookings(AppointmentSession $session): void
    {
        $filledCapacity = $session->exists ? $session->appointments()->consumingCapacity()->count() : 0;
        if ($session->capacity < $filledCapacity && $session->isDirty('capacity')) {
            throw ValidationException::withMessages(['capacity' => trans('sessions.capacity_below_bookings', ['count' => $filledCapacity])]);
        }
    }

    /** @return Collection<int, Appointment> */
    private function affectedAppointments(AppointmentSession $session): Collection
    {
        if (! $session->exists || (! $session->isDirty(['starts_at', 'ends_at']) && ! $session->isDirty('state'))) {
            return new Collection;
        }

        return $session->appointments()->consumingCapacity()->with('patient.accountUser')->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  list<int>  $appointmentIds
     */
    private function recordSessionChange(AppointmentSession $session, User $actor, ?array $before, array $appointmentIds): void
    {
        $properties = [
            'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id,
            'before' => $before, 'after' => $this->snapshot($session),
        ];
        if ($appointmentIds !== []) {
            $properties['affected_appointment_ids'] = $appointmentIds;
        }

        activity('schedules')->causedBy($actor)->performedOn($session)->withProperties($properties)
            ->log($before === null ? 'create_manual_session' : 'update_session');
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @param  array<string, mixed>  $before
     */
    private function notifyAffectedPatientsAfterCommit(AppointmentSession $session, Collection $appointments, array $before): void
    {
        $after = $this->snapshot($session);
        foreach ($appointments as $appointment) {
            $accountUser = $appointment->patient->accountUser;
            if ($accountUser === null) {
                continue;
            }

            $notification = new SessionChanged($appointment, $session->branch->timezone, $before, $after);
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }

    /** @param array<string, mixed> $attributes */
    private function requestsCancellation(array $attributes): bool
    {
        return ($attributes['state'] ?? null) === SessionState::Cancelled->value;
    }

    private function isCancelling(AppointmentSession $session): bool
    {
        return $session->exists && $session->isDirty('state') && $session->state === SessionState::Cancelled;
    }

    private function isReopening(AppointmentSession $session): bool
    {
        return $session->isDirty('state') && ($session->state === SessionState::Open || $session->getOriginal('state') === SessionState::Cancelled);
    }

    private function ensureNoConflict(AppointmentSession $session): void
    {
        // Sesi Dibatalkan tidak menempati jam dokter, baik sebagai calon maupun sebagai pembanding.
        if ($session->state === SessionState::Cancelled) {
            return;
        }

        $hasSameStart = AppointmentSession::query()->where('doctor_id', $session->doctor_id)->where('starts_at', $session->starts_at)
            ->where('state', '!=', SessionState::Cancelled)
            ->when($session->exists, fn (Builder $query) => $query->whereKeyNot($session->id))->exists();
        if ($hasSameStart) {
            throw ValidationException::withMessages(['start_time' => trans('sessions.duplicate')]);
        }
        $this->ensureNoOverlappingDoctorSession->handleSession($session);
    }

    /** @return array<string, mixed> */
    private function snapshot(AppointmentSession $session): array
    {
        return [
            'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id, 'practice_schedule_id' => $session->practice_schedule_id,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'capacity' => (int) $session->capacity, 'state' => $session->state->value,
        ];
    }
}
