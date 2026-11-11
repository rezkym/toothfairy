<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** D-131: booking lama di mode ubah jadwal; tanpa HP/NIK/akun/klinis. */
class RescheduleAppointmentResource extends JsonResource
{
    public function __construct(private readonly Appointment $appointment, private readonly bool $selfService)
    {
        parent::__construct($appointment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->appointment->session;
        // OQ-05 terbuka: batas sementara DL-45 sama dengan cutoff pembatalan mandiri; petugas tanpa batas.
        $deadline = $this->selfService ? $session->starts_at->subMinutes((int) config('clinic.self_cancellation_cutoff_minutes'))->toISOString() : null;

        return [
            'id' => $this->appointment->id, 'reference_number' => $this->appointment->reference_number,
            'patient_id' => $this->appointment->patient_id, 'patient_name' => $this->appointment->patient->name,
            'doctor_id' => $session->doctor_id, 'doctor_name' => $session->doctor->display_name,
            'branch_id' => $session->branch_id, 'branch_name' => $session->branch->name, 'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'status' => $this->appointment->status->value, 'status_label' => $this->appointment->status->label(),
            'reschedule_deadline_at' => $deadline,
        ];
    }
}
