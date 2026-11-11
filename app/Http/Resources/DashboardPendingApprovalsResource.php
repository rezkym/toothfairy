<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardPendingApprovalsResource extends JsonResource
{
    /** @return array{pendingApprovalsReminderCount: int} */
    public function toArray(Request $request): array
    {
        return ['pendingApprovalsReminderCount' => (int) $this->resource];
    }
}
