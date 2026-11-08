<?php

namespace App\Http\Resources;

use App\Models\DoctorAssistantAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DoctorAssistantAssignment */
class StaffAssistantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->assistantUser->name,
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'status' => $this->status->value, 'status_label' => $this->status->label(), 'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
