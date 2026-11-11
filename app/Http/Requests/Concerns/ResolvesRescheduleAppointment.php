<?php

namespace App\Http\Requests\Concerns;

use App\Models\Appointment;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\Gate;

/** D-131: query opsional `reschedule_appointment_id` membuka mode ubah jadwal di halaman booking/walk-in. */
trait ResolvesRescheduleAppointment
{
    private ?Appointment $rescheduleTarget = null;

    protected function resolveRescheduleAppointment(string $ability, bool $selectsPatient): void
    {
        $id = $this->query('reschedule_appointment_id');
        if (! is_string($id) || ! ctype_digit($id)) {
            return;
        }

        $appointment = Appointment::query()->with(['patient', 'session.doctor', 'session.branch'])->findOrFail((int) $id);
        Gate::authorize($ability, $appointment);
        $this->rescheduleTarget = $appointment;
        $session = $appointment->session;
        $this->mergeIfMissing([
            'branch_id' => $session->branch_id, 'doctor_id' => $session->doctor_id,
            'date' => ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString(),
            ...$selectsPatient ? ['patient_id' => $appointment->patient_id] : [],
        ]);
    }

    public function rescheduleAppointment(): ?Appointment
    {
        return $this->rescheduleTarget;
    }
}
