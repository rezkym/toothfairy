<?php

namespace App\Http\Resources;

use App\Enums\ChangeRequestStatus;
use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin MedicalChangeRequest */
class StaffMedicalChangeRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $visit = $this->medicalRecord->visit;
        $fields = array_values(array_filter(MedicalRecordField::cases(), fn (MedicalRecordField $field): bool => $field !== MedicalRecordField::Odontogram && array_key_exists($field->value, $this->proposed_values)));
        $keys = array_map(fn (MedicalRecordField $field): string => $field->value, $fields);
        $user = $request->user();
        $canReview = ! $user->hasRole('superadmin') && $user->hasRole('doctor')
            && $user->can('medical-records.view') && $user->can('medical-records.edit')
            && $visit->doctor->user_id === $user->id && $this->status === ChangeRequestStatus::Pending;

        return [
            'id' => $this->id, 'visit_id' => $visit->id, 'patient_name' => $visit->patient->name,
            'medical_record_number' => $visit->patient->medical_record_number,
            'doctor_name' => $visit->doctor->display_name, 'branch_name' => $visit->branch->name,
            'branch_timezone' => $visit->branch->timezone, 'requested_by_name' => $this->requestedByUser->name,
            'created_at' => $this->created_at->toISOString(), 'status' => $this->status->value, 'status_label' => $this->status->label(),
            'reason' => $this->reason, 'review_note' => $this->review_note, 'reviewed_at' => $this->reviewed_at?->toISOString(),
            'fields' => EnumOptionResource::collection($fields)->resolve($request),
            'before_values' => Arr::only($this->before_values, $keys), 'proposed_values' => Arr::only($this->proposed_values, $keys),
            'can' => ['approve' => $canReview, 'reject' => $canReview],
        ];
    }
}
