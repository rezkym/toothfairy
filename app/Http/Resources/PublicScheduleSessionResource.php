<?php

namespace App\Http\Resources;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Support\ClinicClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicScheduleSessionResource extends JsonResource
{
    public function __construct(private readonly AppointmentSession $session, private readonly Doctor $doctor, private readonly Branch $branch)
    {
        parent::__construct($session);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $remainingCapacity = $this->session->capacity - (int) $this->session->getAttribute('filled_capacity');
        $isFinished = ClinicClock::isSessionFinished($this->session->ends_at);

        return [
            'id' => $this->session->id, 'doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name,
            'branch_id' => $this->branch->id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'starts_at' => $this->session->starts_at->toISOString(), 'ends_at' => $this->session->ends_at->toISOString(),
            'capacity' => (int) $this->session->capacity, 'remaining_capacity' => $remainingCapacity, 'is_full' => $remainingCapacity <= 0,
            'state' => $this->session->state->value, 'state_label' => $this->session->state->label(),
            'is_running' => ClinicClock::isSessionRunning($this->session->starts_at, $this->session->ends_at), 'is_finished' => $isFinished,
            'can_book' => $this->session->state === SessionState::Open && ! $isFinished && $remainingCapacity > 0,
            'queue_version' => (int) $this->session->queue_version,
            'delay_minutes' => $this->delayMinutes(),
        ];
    }

    /** D-524: hanya menit jadwal mundur aktif; zona cabang dari cabang yang sudah diterima resource ini, tanpa query. */
    private function delayMinutes(): ?int
    {
        if (! $this->session->relationLoaded('branch')) {
            $this->session->setRelation('branch', $this->branch);
        }

        return $this->session->currentDelayMinutes(now('UTC'));
    }
}
