<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicalChangeRequestFiltersResource extends JsonResource
{
    /** @return array{status: string, q: string|null} */
    public function toArray(Request $request): array
    {
        return ['status' => $this->resource['status'], 'q' => $this->resource['q']];
    }
}
