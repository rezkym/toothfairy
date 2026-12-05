<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentSession */
class QueueSessionOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $now = now('UTC');

        return [
            'id' => $this->id, 'doctor_name' => $this->doctor->display_name,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at->toISOString(),
            'state' => $this->state->value, 'state_label' => $this->state->label(),
            'is_running' => $this->starts_at <= $now && $this->ends_at > $now,
        ];
    }
}
