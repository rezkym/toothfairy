<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PendingDelegationRequestsCountResource extends JsonResource
{
    /** @return array{pendingDelegationRequestsCount: int} */
    public function toArray(Request $request): array
    {
        return ['pendingDelegationRequestsCount' => (int) $this->resource];
    }
}
