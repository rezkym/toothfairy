<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportFiltersResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $filters */
        $filters = $this->resource;

        return [
            'period' => $filters['period'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
            'branch_id' => $filters['branch_id'], 'doctor_id' => $filters['doctor_id'],
            'status' => $filters['status'], 'source' => $filters['source'],
        ];
    }
}
