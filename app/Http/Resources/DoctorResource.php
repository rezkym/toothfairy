<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Doctor */
class DoctorResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user->name,
            'display_name' => $this->display_name,
            'branches' => BranchOptionResource::collection($this->branches)->resolve($request),
            'late_after_minutes' => $this->late_after_minutes,
            'assistants_count' => (int) $this->resource->getAttribute('assistants_count'),
            'is_active' => $this->is_active,
        ];
    }
}
