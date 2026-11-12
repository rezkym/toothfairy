<?php

namespace App\Http\Resources;

use App\Models\DoctorAssistantAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DoctorAssistantAssignment */
class DelegationAssistantOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'assistant_user_id' => $this->assistant_user_id, 'name' => $this->assistantUser->name,
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
        ];
    }
}
