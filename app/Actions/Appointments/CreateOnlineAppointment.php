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
    ) {}

    public function handle(User $owner, Patient $patient, AppointmentSession $session): Appointment
    {
        return DB::transaction(function () use ($owner, $patient, $session): Appointment {
            $currentSession = AppointmentSession::query()->with('branch')->lockForUpdate()->whereKey($session->id)->firstOrFail();
            $currentPatient = Patient::query()->whereKey($patient->id)->firstOrFail();
            if (! $owner->ownsPatient($currentPatient)) {
                throw ValidationException::withMessages(['patient_id' => __('appointments.patient_unavailable')]);
            }

            $this->ensureAppointmentSessionAvailable->handle($currentPatient, $currentSession);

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
