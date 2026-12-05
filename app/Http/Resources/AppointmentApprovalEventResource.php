<?php

namespace App\Http\Resources;

use App\Models\AppointmentEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentEvent */
class AppointmentApprovalEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'event_type' => $this->event_type->value, 'event_type_label' => $this->event_type->label(),
            'from_status' => $this->from_status?->value, 'from_status_label' => $this->from_status?->label(),
            'to_status' => $this->to_status?->value, 'to_status_label' => $this->to_status?->label(),
            'from_sort_order' => $this->from_sort_order, 'to_sort_order' => $this->to_sort_order,
            'reason' => $this->reason, 'occurred_at' => $this->occurred_at->toISOString(),
        ];
    }
}
