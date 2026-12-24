<?php

namespace App\Http\Resources;

use App\Enums\ToothSurface;
use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\Visit;
use App\Support\OdontogramEntries;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Visit */
class StaffOdontogramResource extends JsonResource
{
    /**
     * `$latest` = `LatestOdontogram::forVisit` untuk pembaca ini, dihitung pemanggil agar pembacaan lintas dokter bisa dicatat
     * sebelum render dengan data yang sama [D-191 (c)].
     *
     * @param  Collection<int, OdontogramEntry>  $latest
     */
    public function __construct(Visit $resource, protected Collection $latest)
    {
        parent::__construct($resource);
    }

    /** @return array{entries: list<array<string, mixed>>, latest: list<array<string, mixed>>, conditions: list<array<string, mixed>>, surfaces: list<array{value: string, label: string}>, version: int, can: array{update: bool}} */
    public function toArray(Request $request): array
    {
        $entries = $this->resource->odontogramEntries()->with('toothCondition')->get()
            ->sort(fn (OdontogramEntry $a, OdontogramEntry $b): int => OdontogramEntries::sortKey($a->tooth_number, $a->surface?->value)
                <=> OdontogramEntries::sortKey($b->tooth_number, $b->surface?->value));

        return [
            'entries' => array_values($entries->map(fn (OdontogramEntry $entry): array => $this->row($entry))->all()),
            'latest' => array_values($this->latest->map(fn (OdontogramEntry $entry): array => [
                ...$this->row($entry),
                'recorded_on' => CarbonImmutable::parse($entry->getAttribute('source_started_at'), 'UTC')->toISOString(),
            ])->all()),
            'conditions' => array_values(ToothCondition::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (ToothCondition $condition): array => [
                    'id' => $condition->id, 'code' => $condition->code, 'label' => $condition->label,
                    'symbol' => $condition->symbol, 'color' => $condition->color,
                ])->all()),
            'surfaces' => array_map(fn (ToothSurface $surface): array => ['value' => $surface->value, 'label' => $surface->label()], ToothSurface::cases()),
            'version' => $this->resource->odontogram_version,
            'can' => ['update' => $request->user()->can('updateOdontogram', $this->resource)],
        ];
    }

    /** @return array<string, mixed> */
    private function row(OdontogramEntry $entry): array
    {
        return [
            'tooth_number' => $entry->tooth_number, 'surface' => $entry->surface?->value,
            'surface_label' => OdontogramEntries::surfaceLabel($entry->surface?->value),
            'tooth_condition_id' => $entry->tooth_condition_id, 'condition_label' => $entry->toothCondition->label, 'note' => $entry->note,
        ];
    }
}
