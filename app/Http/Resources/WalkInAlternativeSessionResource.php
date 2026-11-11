<?php

namespace App\Http\Resources;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentSession */
class WalkInAlternativeSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $remaining = (int) $this->getAttribute('remaining_capacity');
        $finished = ClinicClock::isSessionFinished($this->ends_at);

        return [
            'id' => $this->id, 'doctor_id' => $this->doctor_id, 'branch_id' => $this->branch_id,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at->toISOString(),
            'state' => $this->state->value, 'capacity' => (int) $this->capacity,
            'filled_capacity' => (int) $this->getAttribute('filled_capacity'), 'remaining_capacity' => $remaining,
            'doctor_name' => $this->doctor->display_name, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'state_label' => $this->state->label(), 'is_running' => ClinicClock::isSessionRunning($this->starts_at, $this->ends_at),
            'is_finished' => $finished, 'is_full' => $remaining <= 0,
            'can_book' => $this->state === SessionState::Open && ! $finished && $remaining > 0,
        ];
    }
}
