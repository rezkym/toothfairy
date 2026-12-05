<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentSession */
class SessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $filledCapacity = (int) $this->resource->filled_capacity;

        return [
            'id' => $this->id, 'doctor_id' => $this->doctor_id, 'branch_id' => $this->branch_id,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at->toISOString(),
            'branch_timezone' => $this->branch->timezone, 'capacity' => (int) $this->capacity,
            'filled_capacity' => $filledCapacity, 'remaining_capacity' => $this->capacity - $filledCapacity,
            'state' => $this->state->value, 'state_label' => $this->state->label(),
            'affected_appointments' => AffectedAppointmentResource::collection($this->resource->getRelation('affectedAppointments'))->resolve($request),
        ];
    }
}
