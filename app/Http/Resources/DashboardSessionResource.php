<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentSession */
class DashboardSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $summary = (new SessionSummaryResource($this->resource))->resolve($request);

        return [
            ...QueueSessionOptionResource::make($this->resource)->resolve($request),
            'capacity' => $summary['capacity'],
            'filled_capacity' => (int) $this->resource->getAttribute('filled_capacity'),
            'remaining_capacity' => $summary['remaining_capacity'],
            'current_queue_number' => $summary['current_queue_number'],
            'queue_url' => $request->user()->can('queue.manage') ? route('staff.queue.show', ['session_id' => $this->id], false) : null,
        ];
    }
}
