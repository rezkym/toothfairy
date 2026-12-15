<?php

namespace App\Actions\Appointments;

use App\Enums\SessionState;
use App\Exceptions\AppointmentCapacityExceeded;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Validation\ValidationException;

class EnsureAppointmentSessionAvailable
{
    public function handle(Patient $patient, AppointmentSession $session): void
    {
        // D-230/232: dicek paling awal, untuk semua pelaku termasuk Superadmin; pendaftaran lama tidak disentuh.
        if (! $session->hasActivePractice()) {
            throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
        }

        if ($session->state !== SessionState::Open || ClinicClock::isSessionFinished($session->ends_at)) {
            throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
        }

        if ($session->starts_at->greaterThanOrEqualTo($session->bookingHorizonEndsAt())) {
            throw ValidationException::withMessages(['appointment_session_id' => __('appointments.beyond_horizon', [
                'months' => (int) config('clinic.booking_horizon_months'),
            ])]);
        }

        $existingAppointment = $session->appointments()->occupyingSameSession()->where('patient_id', $patient->id)->first();
        if ($existingAppointment !== null) {
            throw ValidationException::withMessages(['patient_id' => __('appointments.duplicate', [
                'name' => $patient->name,
                'status' => $existingAppointment->status->label(),
            ])]);
        }

        if ($session->appointments()->consumingCapacity()->count() >= $session->capacity) {
            throw new AppointmentCapacityExceeded;
        }
    }
}
