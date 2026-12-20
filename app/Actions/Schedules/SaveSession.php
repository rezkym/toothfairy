<?php

namespace App\Actions\Schedules;

use App\Actions\Appointments\CancelSessionAppointments;
use App\Actions\Appointments\EnsureNoOverlappingAppointment;
use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentWhatsappType;
use App\Enums\BranchOpeningState;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Notifications\SessionChanged;
use App\Support\AppointmentWhatsappMessage;
use App\Support\BranchOpeningHours;
use App\Support\ClinicClock;
use App\Support\SessionAttentionAssessment;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

class SaveSession
{
    public function __construct(
        private readonly EnsureNoOverlappingAppointment $ensureNoOverlappingAppointment,
        private readonly EnsureNoOverlappingDoctorSession $ensureNoOverlappingDoctorSession,
        private readonly CancelSessionAppointments $cancelSessionAppointments,
        private readonly UpdateDoctorLateTolerance $updateDoctorLateTolerance,
        private readonly BranchOpeningHours $branchOpeningHours,
        private readonly SessionAttentionAssessment $sessionAttentionAssessment,
        private readonly QueueAppointmentWhatsapp $queueWhatsapp,
        private readonly AppointmentWhatsappMessage $whatsappMessage,
    ) {}

    /**
     * Sesi manual baru membawa `late_after_minutes`, wajib selama toleransi dokter kosong [D-648].
     *
     * `$whatsappFor` memberi pilihan pop-up Kirim WhatsApp per id pendaftaran terdampak (D-850, D-856, D-857): wajib bila jam atau tanggal
     * berubah, atau sesi dibatalkan, dan ada pendaftaran terdampak; null berarti petugas tidak memilih.
     *
     * @param  array<string, mixed>  $attributes
     * @param  Closure(int): WhatsappSendChoice|null  $whatsappFor
     */
    public function handle(?AppointmentSession $session, array $attributes, User $actor, ?Closure $whatsappFor = null): AppointmentSession
    {
        // Identitas dokter dan cabang tidak dapat diubah; baca sebelum transaksi agar snapshot tidak terbentuk sebelum menunggu kunci.
        $stored = $session === null ? null : AppointmentSession::query()->whereKey($session->id)->firstOrFail(['id', 'doctor_id', 'branch_id']);
        $doctorId = (int) ($stored === null ? $attributes['doctor_id'] : $stored->doctor_id);
        $branchId = (int) ($stored === null ? $attributes['branch_id'] : $stored->branch_id);
        // D-633, D-645: pasien sesi yang akan digeser atau dibatalkan dibaca di luar transaksi (alasan di `EnsureNoOverlappingAppointment::patientIdsOfSession`).
        $patientIds = $session !== null && (Arr::hasAny($attributes, ['date', 'start_time', 'end_time']) || $this->requestsCancellation($attributes))
            ? $this->ensureNoOverlappingAppointment->patientIdsOfSession($session) : [];
        try {
            return DB::transaction(function () use ($session, $attributes, $actor, $whatsappFor, $doctorId, $branchId, $patientIds): AppointmentSession {
                $current = $this->lockSession($session, $attributes, $doctorId, $branchId, $patientIds);
                $this->authorizeSession($current, $actor);
                $before = $current->exists ? $current->auditValues() : null;
                $this->ensureUnfinished($current);
                $this->fillSession($current, $attributes);
                $this->validateMutation($current);
                if ($current->exists && ! $current->isDirty()) {
                    return $current;
                }

                $isCancelling = $this->isCancelling($current);
                // D-857: sebelum `save`, karena sesudahnya `getRawOriginal` sudah berisi jam baru.
                $scheduleBefore = $isCancelling ? $this->scheduleBefore($current) : null;
                // D-645: jam sebelum perubahan, karena itu yang dikenal pasien bila jam dan status diubah dalam satu simpanan.
                $affectedAppointments = $isCancelling
                    ? $this->cancelSessionAppointments->handle($current, $actor, $current->getOriginal('starts_at'), $current->getOriginal('ends_at'))
                    : $this->affectedAppointments($current);
                $this->ensureWhatsappChosen($current, $isCancelling, $affectedAppointments, $whatsappFor);
                $current->queue_version = $current->exists ? $current->queue_version + 1 : 0;
                $this->clearAttentionMarkOnShift($current, $isCancelling);
                $current->save();
                $this->recordSessionChange($current, $actor, $before, array_values($affectedAppointments
                    ->map(fn (Appointment $appointment): int => $appointment->id)->all()));
                if ($before === null) {
                    $this->updateDoctorLateTolerance->fillWhenEmpty($current->doctor, isset($attributes['late_after_minutes']) ? (int) $attributes['late_after_minutes'] : null, $actor);
                }

                if ($scheduleBefore !== null) {
                    $this->queueWhatsapp($scheduleBefore, $affectedAppointments, AppointmentWhatsappType::CancelledWithSession, $actor, $whatsappFor);
                }
                if ($before !== null && ! $isCancelling) {
                    $this->notifyAffectedPatientsAfterCommit($current, $affectedAppointments, $before);
                    if ($current->wasChanged(['starts_at', 'ends_at'])) {
                        $this->queueWhatsapp($current, $affectedAppointments, AppointmentWhatsappType::Rescheduled, $actor, $whatsappFor);
                    }
                }

                return $current;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['start_time' => trans('sessions.duplicate')]);
        }
    }

    /**
     * D-670, D-671: sesi berpasien bertanda `attention_reason` yang jam atau tanggalnya digeser petugas (bukan dibatalkan) tidak perlu
     * ditangani lagi, kecuali tanggal barunya punya pengecualian dokter. Tanpa catatan aktivitas sendiri; `queue_version` sudah naik karena geser.
     */
    private function clearAttentionMarkOnShift(AppointmentSession $session, bool $isCancelling): void
    {
        if ($isCancelling || ! $session->exists || $session->attention_reason === null || ! $session->isDirty(['starts_at', 'ends_at'])) {
            return;
        }

        $session->attention_reason = $this->sessionAttentionAssessment->reasonAfterShift($session);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $patientIds
     */
    private function lockSession(?AppointmentSession $session, array $attributes, int $doctorId, int $branchId, array $patientIds): AppointmentSession
    {
        // D-100: dokter dikunci lebih dulu agar dua sesi manual berbeda tidak lolos pemeriksaan bentrok bersamaan.
        $doctor = Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
        // D-680: kunci bersama cabang sesudah dokter, sebelum bacaan biasa lain; Action jam buka mengunci baris yang sama.
        $branch = Branch::query()->whereKey($branchId)->sharedLock()->firstOrFail();
        $current = $session === null ? new AppointmentSession([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'practice_schedule_id' => null,
            'state' => SessionState::Open, 'queue_version' => 0, 'current_appointment_id' => null,
        ]) : AppointmentSession::query()->lockForUpdate()->findOrFail($session->id);
        // D-631/D-633: baris pasien dikunci sesudah dokter dan sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
        $this->ensureNoOverlappingAppointment->lockPatients($patientIds);
        $current->setRelation('doctor', $doctor);
        $current->setRelation('branch', $branch);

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

        $isTimeSet = ! $session->exists || $session->isDirty(['starts_at', 'ends_at']);
        if ($isTimeSet) {
            $this->validateHorizon($session);
        }
        $this->validateTime($session);
        $this->validateCapacityAndBookings($session);
        if ($isTimeSet) {
            $this->validateLength($session);
        }
        if ($isTimeSet || $this->isReopening($session)) {
            $this->validateOpeningHours($session);
            $this->ensureNoConflict($session);
        }
        if ($session->exists && $session->state !== SessionState::Cancelled && $session->isDirty(['starts_at', 'ends_at'])) {
            $this->ensureNoOverlappingAppointment->handleSessionShift($session);
        }
    }

    /**
     * D-678: tanggal sesi manual paling lambat tanggal terakhir yang masih dapat dipesan menurut `bookingHorizonEndsAt()`, tanggal terakhir
     * termasuk. Berlaku untuk sesi baru dan sesi yang jam atau tanggalnya diubah.
     */
    private function validateHorizon(AppointmentSession $session): void
    {
        $horizonEndsAt = $session->bookingHorizonEndsAt();
        if ($session->starts_at->lessThan($horizonEndsAt)) {
            return;
        }

        throw ValidationException::withMessages(['date' => trans('sessions.after_horizon', [
            'date' => ClinicClock::sessionDate($horizonEndsAt->subDay(), $session->branch->timezone),
        ])]);
    }

    /**
     * D-503, D-515, D-675: sesi berada di dalam jam buka cabang pada tanggal lokalnya. Sesi yang menjadi Dibatalkan tidak menempati jam
     * dokter dan tidak diperiksa, sama dengan `ensureNoConflict`.
     */
    private function validateOpeningHours(AppointmentSession $session): void
    {
        if ($session->state === SessionState::Cancelled) {
            return;
        }

        $timezone = $session->branch->timezone;
        $start = ClinicClock::toBranchTimezone($session->starts_at, $timezone);
        $end = ClinicClock::toBranchTimezone($session->ends_at, $timezone);
        $opening = $this->branchOpeningHours->forDate($session->branch, $start->toDateString());
        if ($opening->contains($start->format('H:i'), $end->format('H:i'))) {
            return;
        }

        $date = ClinicClock::sessionDate($session->starts_at, $timezone);
        throw ValidationException::withMessages(['start_time' => match ($opening->state) {
            BranchOpeningState::NotConfigured => trans('sessions.opening_hours_not_configured'),
            BranchOpeningState::Closed => trans('sessions.branch_closed', ['date' => $date]),
            BranchOpeningState::Open => trans('sessions.outside_opening_hours', ['date' => $date, 'hours' => $opening->range()]),
        }]);
    }

    /**
     * D-647: di dalam blok jadwal aktif dokter itu di cabang itu pada hari lokal yang sama, batas blok berlaku (sudah terpenuhi); di luar
     * blok, lama sesi tidak melebihi lama jam buka cabang pada tanggal lokal itu. Cabang tutup atau jam bukanya belum diatur tidak
     * menolak di sini; penolakannya dimiliki `validateOpeningHours`.
     */
    private function validateLength(AppointmentSession $session): void
    {
        $timezone = $session->branch->timezone;
        $start = ClinicClock::toBranchTimezone($session->starts_at, $timezone);
        $end = ClinicClock::toBranchTimezone($session->ends_at, $timezone);
        $isInsideBlock = PracticeSchedule::query()->where('doctor_id', $session->doctor_id)->where('branch_id', $session->branch_id)
            ->where('is_active', true)->where('day_of_week', $start->dayOfWeekIso)
            ->where('start_time', '<=', $start->format('H:i:s'))->where('end_time', '>=', $end->format('H:i:s'))->exists();
        if ($isInsideBlock) {
            return;
        }

        $opening = $this->branchOpeningHours->forDate($session->branch, $start->toDateString());
        if (! $opening->isOpen()) {
            return;
        }

        // Sesudah isOpen(), jam buka dan tutup pasti terisi; bila tidak, itu kesalahan program, bukan data pengguna.
        if ($opening->startsAtUtc === null || $opening->endsAtUtc === null) {
            throw new LogicException('Cabang buka tetapi jam buka atau jam tutupnya kosong.');
        }

        $limit = (int) $opening->startsAtUtc->diffInMinutes($opening->endsAtUtc);
        if ((int) $start->diffInMinutes($end) > $limit) {
            throw ValidationException::withMessages(['end_time' => trans('sessions.length_above_opening_hours', [
                'minutes' => $limit, 'date' => ClinicClock::sessionDate($session->starts_at, $timezone),
            ])]);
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

    /**
     * D-856, D-857: jam atau tanggal berubah, atau sesi dibatalkan, dan ada pendaftaran terdampak (pada pembatalan: yang ikut batal), maka
     * petugas wajib memilih Kirim atau Jangan kirim. Perubahan lain (kuota, status bukan Dibatalkan) dan sesi tanpa pendaftaran terdampak
     * tidak mewajibkannya.
     *
     * @param  Collection<int, Appointment>  $affected
     */
    private function ensureWhatsappChosen(AppointmentSession $session, bool $isCancelling, Collection $affected, ?Closure $whatsappFor): void
    {
        $notifies = $isCancelling || ($session->exists && $session->isDirty(['starts_at', 'ends_at']));
        if ($whatsappFor === null && $notifies && $affected->isNotEmpty()) {
            throw ValidationException::withMessages(['whatsapp_send' => trans('appointments.whatsapp_send_required')]);
        }
    }

    /**
     * D-857: salinan sesi dengan jam sebelum simpanan (id sama, dokter dan cabang dimuat) yang dikenal pasien; pesan batal sesi dan potret
     * kaitannya memakai jam ini, sama dengan notifikasi website (`CancelSessionAppointments`, 09/spec §4.10 butir 2).
     */
    private function scheduleBefore(AppointmentSession $session): AppointmentSession
    {
        $before = $session->newFromBuilder($session->getRawOriginal());
        $before->setRelation('doctor', $session->doctor);
        $before->setRelation('branch', $session->branch);

        return $before;
    }

    /**
     * D-850, D-857: satu pesan per pendaftaran terdampak sesuai pilihan petugas. `$schedule` adalah sesi yang jadwalnya tertulis di pesan:
     * jadwal baru untuk DIPINDAHKAN (dibuat sesudah sesi disimpan), jadwal sebelum simpanan untuk DIBATALKAN karena sesi dibatalkan.
     * Perubahan yang hanya mengubah status (selain Dibatalkan) tidak mengirim pesan.
     *
     * @param  Collection<int, Appointment>  $appointments
     */
    private function queueWhatsapp(AppointmentSession $schedule, Collection $appointments, AppointmentWhatsappType $type, User $actor, ?Closure $whatsappFor): void
    {
        if ($whatsappFor === null) {
            return;
        }

        foreach ($appointments as $appointment) {
            $appointment->setRelation('session', $schedule);
            $choice = $whatsappFor($appointment->id);
            $choice->queueFor($this->queueWhatsapp, $this->whatsappMessage, $appointment, $type, $actor, $choice->reason);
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
            'before' => $before, 'after' => $session->auditValues(),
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
        $after = $session->auditValues();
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
}
