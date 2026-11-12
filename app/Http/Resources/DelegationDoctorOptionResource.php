<?php

namespace App\Http\Resources;

use App\Models\DoctorAssistantAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DoctorAssistantAssignment */
class DelegationDoctorOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'doctor_id' => $this->doctor_id, 'doctor_name' => $this->doctor->display_name,
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
        ];
    }
}
