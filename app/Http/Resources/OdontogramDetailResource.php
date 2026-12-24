<?php

namespace App\Http\Resources;

use App\Enums\AdditionalToothSurface;
use App\Enums\PeriodontalSite;
use App\Models\PeriodontalMeasurement;
use App\Models\PeriodontalToothVersion;
use App\Models\Visit;
use App\Support\PeriodontalMeasurements;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Visit */
class OdontogramDetailResource extends JsonResource
{
    public function __construct(Visit $visit, private readonly bool $canUpdate)
    {
        parent::__construct($visit);
    }

    /** @return array{additional_surfaces: list<array{value: string, label: string, anterior_only: bool}>, periodontal: array<string, mixed>} */
    public function toArray(Request $request): array
    {
        return [
            'additional_surfaces' => array_map(static fn (AdditionalToothSurface $surface): array => [
                'value' => $surface->value,
                'label' => $surface->label(),
                'anterior_only' => $surface->isAnteriorOnly(),
            ], AdditionalToothSurface::cases()),
            'periodontal' => [
                'sites' => array_map(static fn (PeriodontalSite $site): array => [
                    'value' => $site->value,
                    'label_upper' => $site->label(upperJaw: true),
                    'label_lower' => $site->label(upperJaw: false),
                ], PeriodontalSite::cases()),
                'measurements' => $this->periodontalMeasurements->values()->map(static fn (PeriodontalMeasurement $measurement): array => [
                    'tooth_number' => $measurement->tooth_number,
                    ...PeriodontalMeasurements::siteData($measurement),
                ])->all(),
                'limits' => [
                    'probing_depth_max' => PeriodontalMeasurements::PROBING_DEPTH_MAX,
                    'probing_depth_over' => PeriodontalMeasurements::PROBING_DEPTH_OVER,
                    'recession_min' => PeriodontalMeasurements::RECESSION_MIN,
                    'recession_max' => PeriodontalMeasurements::RECESSION_MAX,
                ],
                'can' => ['update' => $this->canUpdate],
                // Hanya untuk yang boleh menyimpan; portal pasien tidak menerima versi.
                ...($this->canUpdate ? ['versions' => $this->toothVersions()] : []),
            ],
        ];
    }

    /** @return list<array{tooth_number: int, version: int}> */
    private function toothVersions(): array
    {
        return array_values($this->resource->periodontalToothVersions()->orderBy('tooth_number')->get()
            ->map(static fn (PeriodontalToothVersion $row): array => ['tooth_number' => $row->tooth_number, 'version' => $row->version])
            ->all());
    }
}
