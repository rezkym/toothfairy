<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PendingApprovalsCountResource extends JsonResource
{
    /** @return array{pendingApprovalsCount: int} */
    public function toArray(Request $request): array
    {
        return ['pendingApprovalsCount' => (int) $this->resource];
    }
}
