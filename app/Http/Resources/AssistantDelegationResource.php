<?php

namespace App\Http\Resources;

use App\Models\MedicalEditDelegation;
use Illuminate\Http\Request;

/** @mixin MedicalEditDelegation */
class AssistantDelegationResource extends StaffDelegationResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'doctor_id' => $this->doctor_id, 'doctor_name' => $this->doctor->display_name];
    }
}
