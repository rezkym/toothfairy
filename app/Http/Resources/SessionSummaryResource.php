<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionSummaryResource extends JsonResource
{
    public function __construct(private readonly AppointmentSession $session)
    {
        parent::__construct($session);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $current = $this->session->currentAppointment;
        $isServing = $current !== null && $current->appointment_session_id === $this->session->id
            && $current->status === AppointmentStatus::InService;

        return [
            'session_id' => $this->session->id,
            'queue_version' => (int) $this->session->queue_version,
            'capacity' => (int) $this->session->capacity,
            'remaining_capacity' => $this->session->capacity - (int) $this->session->getAttribute('filled_capacity'),
            'current_queue_number' => $isServing ? $current->queue_number : null,
            'server_time' => now('UTC')->toISOString(),
            // D-524: pasien dan umum hanya menerima menit jadwal mundur aktif; `unserved_count` dihitung bersama `filled_capacity`.
            'delay_minutes' => $this->session->activeDelayMinutes(now('UTC'), (int) $this->session->getAttribute('unserved_count') > 0),
        ];
    }
}
