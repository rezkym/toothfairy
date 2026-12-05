<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentSession */
class AppointmentApprovalSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $filledCapacity = (int) $this->resource->filled_capacity;

        return [
            'id' => $this->id, 'doctor_id' => $this->doctor_id, 'doctor_name' => $this->doctor->display_name,
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at->toISOString(),
            'state' => $this->state->value, 'state_label' => $this->state->label(),
            'capacity' => (int) $this->capacity, 'filled_capacity' => $filledCapacity, 'remaining_capacity' => $this->capacity - $filledCapacity,
            'is_running' => ClinicClock::isSessionRunning($this->starts_at, $this->ends_at),
            'is_finished' => ClinicClock::isSessionFinished($this->ends_at),
        ];
    }
}
