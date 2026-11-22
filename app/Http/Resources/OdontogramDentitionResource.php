<?php

namespace App\Http\Resources;

use App\Models\Visit;
use App\Support\DentitionSuggestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Visit */
class OdontogramDentitionResource extends JsonResource
{
    public function __construct(Visit $visit, private readonly bool $canUpdate)
    {
        parent::__construct($visit);
    }

    /** @return array{preference: string|null, suggested: string|null, age_years: int|null, can: array{update: bool}} */
    public function toArray(Request $request): array
    {
        return [
            'preference' => $this->patient->dentitionPreference?->dentition?->value,
            ...DentitionSuggestion::forVisit($this->resource),
            'can' => ['update' => $this->canUpdate],
        ];
    }
}
