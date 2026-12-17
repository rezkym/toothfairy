<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Header sesi halaman antrean petugas (D-148); `now_serving_number` dari appointment berstatus in_service. Jadwal mundur aktif lengkap
 * dengan alasan, catatan, pelaku, dan jam hanya untuk petugas (domains/05-queue/backend.md §5).
 */
class QueueSessionResource extends JsonResource
{
    /**
     * @param  array{active_minutes: ?int, can_manage: bool, blocked_reason: ?string}  $delay
     * @param  ?int  $pastHoursUnservedCount  Tanda "Melewati jam praktik" dari `AppointmentSession::pastHoursUnservedCount` (D-781).
     */
    public function __construct(private readonly AppointmentSession $session, private readonly ?int $nowServingNumber, private readonly array $delay, private readonly ?int $pastHoursUnservedCount)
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
            'delay' => $this->activeDelay(),
            'can_manage_delay' => $this->delay['can_manage'],
            'delay_blocked_reason' => $this->delay['blocked_reason'],
            'past_hours_unserved_count' => $this->pastHoursUnservedCount,
        ];
    }

    /** @return array{minutes: int, reason: ?string, reason_label: ?string, note: ?string, set_by_name: ?string, set_at: ?string}|null */
    private function activeDelay(): ?array
    {
        if ($this->delay['active_minutes'] === null) {
            return null;
        }

        return [
            'minutes' => $this->delay['active_minutes'],
            'reason' => $this->session->delay_reason?->value, 'reason_label' => $this->session->delay_reason?->label(),
            'note' => $this->session->delay_note, 'set_by_name' => $this->session->delaySetBy?->name,
            'set_at' => $this->session->delay_set_at?->toISOString(),
        ];
    }
}
