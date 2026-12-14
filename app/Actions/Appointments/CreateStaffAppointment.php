<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Exceptions\AppointmentCapacityExceeded;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateStaffAppointment
{
    public function __construct(
        private readonly GenerateAppointmentReference $generateAppointmentReference,
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureAppointmentSessionAvailable $ensureAppointmentSessionAvailable,
        private readonly EnsureNoOverlappingAppointment $ensureNoOverlappingAppointment,
    ) {}

    /** @param list<int> $excludedAppointmentIds pendaftaran yang tidak dihitung pada pemeriksaan jam beririsan (asal yang sedang dipindah, D-500) */
    public function handle(User $creator, Patient $patient, AppointmentSession $session, array $excludedAppointmentIds = []): Appointment
    {
        return DB::transaction(function () use ($creator, $patient, $session, $excludedAppointmentIds): Appointment {
            $currentSession = AppointmentSession::query()->lockForUpdate()->findOrFail($session->id);
            // D-631: baris pasien dikunci segera sesudah sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
            $currentPatient = Patient::query()->lockForUpdate()->findOrFail($patient->id);
            $currentSession->load(['doctor', 'branch']);
            Gate::forUser($creator)->authorize('createForStaff', [Appointment::class, $currentSession]);
            try {
                $this->ensureAppointmentSessionAvailable->handle($currentPatient, $currentSession);
            } catch (AppointmentCapacityExceeded) {
                throw new AppointmentCapacityExceeded($this->alternativeSessions($currentPatient, $currentSession));
            }
            $this->ensureNoOverlappingAppointment->handle(
                $currentPatient, $currentSession->starts_at, $currentSession->ends_at, $excludedAppointmentIds, EnsureNoOverlappingAppointment::STAFF_MESSAGE,
            );

            $nextQueueNumber = $currentSession->nextQueueNumber();
            $appointment = $currentSession->appointments()->create([
                'patient_id' => $currentPatient->id,
                'created_by_user_id' => $creator->id,
                'reference_number' => $this->generateAppointmentReference->handle($currentSession),
                'source' => AppointmentSource::Offline,
                'status' => AppointmentStatus::Registered,
                'approved_by_user_id' => $creator->id,
                'approved_at' => now(),
                'queue_number' => $nextQueueNumber,
                'sort_order' => $nextQueueNumber,
            ]);
            $this->recordAppointmentEvent->statusChanged($appointment, from: null, actor: $creator);
            $currentSession->increment('queue_version');

            return $appointment;
        });
    }

    /** @return Collection<int, AppointmentSession> */
    private function alternativeSessions(Patient $patient, AppointmentSession $session): Collection
    {
        return AppointmentSession::query()
            ->select(['id', 'doctor_id', 'branch_id', 'starts_at', 'ends_at', 'state', 'capacity'])
            ->where('doctor_id', $session->doctor_id)->where('branch_id', $session->branch_id)
            ->where('starts_at', '>', $session->starts_at)->where('starts_at', '<', $session->bookingHorizonEndsAt())
            ->where('state', SessionState::Open)->where('ends_at', '>', now('UTC'))
            ->whereDoesntHave('appointments', fn (Builder $appointments) => $appointments->occupyingSameSession()->where('patient_id', $patient->id))
            ->withCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)])
            ->having('filled_capacity', '<', DB::raw('capacity'))
            ->orderBy('starts_at')->orderBy('id')->limit((int) config('clinic.alternative_sessions_max'))->get()
            ->each(fn (AppointmentSession $alternative) => $alternative->setAttribute('remaining_capacity', $alternative->capacity - (int) $alternative->getAttribute('filled_capacity')));
    }

    /** @param Builder<Appointment> $appointments */
    private function filterConsumingCapacity(Builder $appointments): void
    {
        $appointments->consumingCapacity();
    }
}
