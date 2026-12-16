<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOnlineAppointment
{
    public function __construct(
        private readonly GenerateAppointmentReference $generateAppointmentReference,
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureAppointmentSessionAvailable $ensureAppointmentSessionAvailable,
        private readonly EnsureNoOverlappingAppointment $ensureNoOverlappingAppointment,
    ) {}

    /** @param list<int> $excludedAppointmentIds pendaftaran yang tidak dihitung pada pemeriksaan jam beririsan (asal yang sedang dipindah, D-500) */
    public function handle(User $owner, Patient $patient, AppointmentSession $session, array $excludedAppointmentIds = []): Appointment
    {
        return DB::transaction(function () use ($owner, $patient, $session, $excludedAppointmentIds): Appointment {
            $currentSession = AppointmentSession::query()->lockForUpdate()->whereKey($session->id)->firstOrFail();
            // D-631: baris pasien dikunci segera sesudah sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
            $currentPatient = Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
            $currentSession->load('branch');
            if (! $owner->ownsPatient($currentPatient)) {
                throw ValidationException::withMessages(['patient_id' => __('appointments.patient_unavailable')]);
            }

            $this->ensureAppointmentSessionAvailable->handle($currentPatient, $currentSession);
            $this->ensureNoOverlappingAppointment->handle(
                $currentPatient, $currentSession->starts_at, $currentSession->ends_at, $excludedAppointmentIds, EnsureNoOverlappingAppointment::PATIENT_MESSAGE,
            );

            $appointment = $currentSession->appointments()->create([
                'patient_id' => $currentPatient->id,
                'created_by_user_id' => $owner->id,
                'reference_number' => $this->generateAppointmentReference->handle($currentSession),
                'source' => AppointmentSource::Online,
                'status' => AppointmentStatus::PendingApproval,
            ]);
            $this->recordAppointmentEvent->statusChanged($appointment, from: null, actor: $owner);
            $currentSession->increment('queue_version');

            return $appointment;
        });
    }
}
