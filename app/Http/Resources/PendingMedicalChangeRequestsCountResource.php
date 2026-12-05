<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PendingMedicalChangeRequestsCountResource extends JsonResource
{
    /** @return array{pendingMedicalChangeRequestsCount: int} */
    public function toArray(Request $request): array
    {
        return ['pendingMedicalChangeRequestsCount' => (int) $this->resource];
    }
}
