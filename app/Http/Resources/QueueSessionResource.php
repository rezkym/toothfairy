<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Header sesi halaman antrean petugas (D-148); `now_serving_number` dari appointment berstatus in_service. */
class QueueSessionResource extends JsonResource
{
    public function __construct(private readonly AppointmentSession $session, private readonly ?int $nowServingNumber)
    {
        parent::__construct($session);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->session->id, 'doctor_name' => $this->session->doctor->display_name,
            'branch_name' => $this->session->branch->name, 'branch_timezone' => $this->session->branch->timezone,
            'starts_at' => $this->session->starts_at->toISOString(), 'ends_at' => $this->session->ends_at->toISOString(),
            'state' => $this->session->state->value, 'state_label' => $this->session->state->label(),
            'queue_version' => $this->session->queue_version, 'now_serving_number' => $this->nowServingNumber,
        ];
    }
}
