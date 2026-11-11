<?php

namespace App\Http\Resources;

use App\Models\AppointmentEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentEvent */
class PatientAppointmentEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'to_status' => $this->to_status?->value, 'to_status_label' => $this->to_status?->label(),
            'reason' => $this->reason, 'occurred_at' => $this->occurred_at->toISOString(),
        ];
    }
}
