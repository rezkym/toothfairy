<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalkInQueueResource extends JsonResource
{
    public function __construct(private readonly Appointment $appointment, private readonly int $newAppointmentId)
    {
        parent::__construct($appointment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->appointment->id, 'queue_number' => $this->appointment->queue_number,
            'patient_name' => $this->appointment->patient->name,
            'status' => $this->appointment->status->value, 'status_label' => $this->appointment->status->label(),
            'is_new' => $this->appointment->id === $this->newAppointmentId,
        ];
    }
}
