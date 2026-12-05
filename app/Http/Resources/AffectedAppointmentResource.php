<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class AffectedAppointmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_number' => $this->reference_number,
            'patient_id' => $this->patient_id,
            'patient_name' => $this->patient->name,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
        ];
    }
}
