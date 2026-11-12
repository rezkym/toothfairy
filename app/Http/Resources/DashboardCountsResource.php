<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardCountsResource extends JsonResource
{
    /** @return array{pending_approval: int, registered_today: int, waiting: int, completed_today: int} */
    public function toArray(Request $request): array
    {
        return [
            'pending_approval' => (int) $this->resource->pending_approval,
            'registered_today' => (int) $this->resource->registered_today,
            'waiting' => (int) $this->resource->waiting,
            'completed_today' => (int) $this->resource->completed_today,
        ];
    }
}
