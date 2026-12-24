<?php

namespace App\Http\Resources;

use App\Models\OdontogramEntry;
use App\Models\Visit;
use App\Support\OdontogramEntries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu kunjungan di riwayat satu gigi (domains/07-odontogram/backend.md §5.6). Kunjungan yang tidak berubah dikirim tanpa isi:
 * browser tidak menerima data yang tidak ditampilkan.
 *
 * @mixin Visit
 */
class ToothHistoryVisitResource extends JsonResource
{
    /** @param Visit $visit memuat `doctor`, `branch`, dan `odontogramEntries` yang sudah disaring ke gigi itu */
    public function __construct(Visit $visit, private readonly bool $isCurrent, private readonly bool $unchanged)
    {
        parent::__construct($visit);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $entries = $this->unchanged ? [] : $this->odontogramEntries
            ->sort(fn (OdontogramEntry $a, OdontogramEntry $b): int => OdontogramEntries::sortKey($a->tooth_number, $a->surface?->value)
                <=> OdontogramEntries::sortKey($b->tooth_number, $b->surface?->value))
            ->map(fn (OdontogramEntry $entry): array => [
                'surface' => $entry->surface?->value,
                'surface_label' => OdontogramEntries::surfaceLabel($entry->surface?->value),
                'tooth_condition_id' => $entry->tooth_condition_id,
                'condition_label' => $entry->toothCondition->label,
                'note' => $entry->note,
            ])->values()->all();

        return [
            'id' => $this->id,
            'started_at' => $this->started_at->toISOString(),
            'branch_timezone' => $this->branch->timezone,
            'doctor_name' => $this->doctor->display_name,
            'is_current' => $this->isCurrent,
            'unchanged' => $this->unchanged,
            'entries' => $entries,
        ];
    }
}
