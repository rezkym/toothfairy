<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Whitelist hasil BuildOperationalReport (DL-32); `filters` dikirim terpisah lewat ReportFiltersResource. */
class OperationalReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $report */
        $report = $this->resource;

        return [
            'timezone' => $report['timezone'], 'counts' => $report['counts'], 'practice_time' => $report['practice_time'],
            'session_delays' => $report['session_delays'], 'status_counts' => $report['status_counts'],
            'visits_by_doctor' => $report['visits_by_doctor'], 'visits_by_branch' => $report['visits_by_branch'],
            'top_treatments' => $report['top_treatments'], 'free_text_treatment_visits' => $report['free_text_treatment_visits'],
            'can_view_treatments' => $report['can_view_treatments'],
        ];
    }
}
