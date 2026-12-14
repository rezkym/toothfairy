<?php

namespace App\Http\Resources;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Branch */
class BranchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'address' => $this->address,
            'timezone' => $this->timezone,
            'is_active' => $this->is_active,
            'contact_phone' => $this->contact_phone,
            'can_manage_opening_hours' => $request->user()->can('manageOpeningHours', $this->resource),
        ];
    }
}
