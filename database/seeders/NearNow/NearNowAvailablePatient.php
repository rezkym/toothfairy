<?php

namespace Database\Seeders\NearNow;

use App\Actions\Appointments\EnsureNoOverlappingAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use Illuminate\Validation\ValidationException;

class NearNowAvailablePatient
{
    public function __construct(private readonly EnsureNoOverlappingAppointment $overlap) {}

    /** @param array<int, Patient> $patients */
    public function pick(array $patients, int $offset, AppointmentSession $session, AppointmentStatus $target): ?Patient
    {
        // Pemilihan tanpa kunci ini mengasumsikan seeder berjalan sendiri. Action pendaftaran tetap memutuskan.
        for ($step = 0; $step < count($patients); $step++) {
            $patient = $patients[($offset + $step) % count($patients)];
            if (in_array($target, [AppointmentStatus::InService, AppointmentStatus::Completed], true)
                && Appointment::query()->where('patient_id', $patient->id)->where('status', AppointmentStatus::InService)->exists()) {
                continue;
            }
            try {
                $this->overlap->handle($patient, $session->starts_at, $session->ends_at, [], EnsureNoOverlappingAppointment::STAFF_MESSAGE);

                return $patient;
            } catch (ValidationException) {
                continue;
            }
        }

        return null;
    }
}
