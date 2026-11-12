<?php

namespace App\Http\Resources;

use App\Enums\DelegationStatus;
use App\Enums\MedicalRecordField;
use App\Models\MedicalEditDelegation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MedicalEditDelegation */
class StaffDelegationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Kedaluwarsa dihitung dari valid_until, bukan disimpan; tepat di valid_until masih Aktif [D-38, D-170].
        $expired = $this->status === DelegationStatus::Active && $this->valid_until->lessThan(now());
        $fields = array_values(array_filter(
            MedicalRecordField::cases(),
            fn (MedicalRecordField $field): bool => in_array($field->value, $this->allowed_fields, true),
        ));

        return [
            'id' => $this->id, 'assistant_name' => $this->assistantUser->name,
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'allowed_fields' => EnumOptionResource::collection($fields)->resolve($request),
            'can_manage_visibility' => $this->can_manage_visibility, 'valid_until' => $this->valid_until->toISOString(),
            'status' => $expired ? 'expired' : $this->status->value,
            'status_label' => $expired ? trans('delegations.expired') : $this->status->label(),
        ];
    }
}
