<?php

namespace App\Http\Resources;

use App\Enums\MedicalRecordField;
use App\Models\MedicalEditDelegationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MedicalEditDelegationRequest */
class StaffDelegationRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $fields = array_values(array_filter(MedicalRecordField::cases(),
            fn (MedicalRecordField $field): bool => in_array($field->value, $this->requested_fields, true)));

        return [
            'id' => $this->id, 'doctor_id' => $this->doctor_id, 'doctor_name' => $this->doctor->display_name,
            'assistant_name' => $this->assistantUser->name, 'branch_id' => $this->branch_id,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'requested_fields' => EnumOptionResource::collection($fields)->resolve($request),
            'requested_valid_until' => $this->requested_valid_until->toISOString(), 'can_manage_visibility' => $this->can_manage_visibility,
            'reason' => $this->reason, 'status' => $this->status->value, 'status_label' => $this->status->label(), 'review_note' => $this->review_note,
        ];
    }
}
