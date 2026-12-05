<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Baris tabel pasien petugas [D-132, D-255]: whitelist identitas walk-in [D-128] + `can_view_detail`. `last_visit` hanya
 * ada bila pemanggil menyertakan kolom `last_visit_at`/`last_visit_timezone` (petugas berhak baca klinis, jawaban orchestrator Q2).
 *
 * @mixin Patient
 */
class StaffPatientListResource extends WalkInPatientResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = [...parent::toArray($request), 'can_view_detail' => (bool) $this->resource->getAttribute('can_view_detail')];
        if ($this->resource->hasAttribute('last_visit_at')) {
            $row['last_visit'] = $this->lastVisit();
        }

        return $row;
    }

    /** @return array{started_at: string, timezone: string}|null */
    private function lastVisit(): ?array
    {
        $startedAt = $this->resource->getAttribute('last_visit_at');
        $timezone = $this->resource->getAttribute('last_visit_timezone');

        return is_string($startedAt) && is_string($timezone)
            ? ['started_at' => Carbon::parse($startedAt, 'UTC')->toISOString(), 'timezone' => $timezone]
            : null;
    }
}
