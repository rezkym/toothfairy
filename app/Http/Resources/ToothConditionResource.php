<?php

namespace App\Http\Resources;

use App\Models\ToothCondition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ToothCondition */
class ToothConditionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'label' => $this->label,
            'symbol' => $this->symbol,
            'color' => $this->color,
            'is_active' => $this->is_active,
        ];
    }
}
