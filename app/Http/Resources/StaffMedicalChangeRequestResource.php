<?php

namespace App\Http\Resources;

use App\Enums\ChangeRequestStatus;
use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use App\Models\ToothCondition;
use App\Support\OdontogramEntries;
use App\Support\TreatmentChoices;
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
        // Usulan pilihan tindakan termasuk bagian Tindakan, walau catatannya tidak diusulkan.
        $fields = array_values(array_filter(MedicalRecordField::cases(), fn (MedicalRecordField $field): bool => array_key_exists($field->value, $this->proposed_values)
            || ($field === MedicalRecordField::Treatment && array_key_exists(TreatmentChoices::FIELD, $this->proposed_values))));
        $keys = array_map(fn (MedicalRecordField $field): string => $field->value, array_filter($fields, fn (MedicalRecordField $field): bool => $field !== MedicalRecordField::Odontogram));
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
            'odontogram' => $this->odontogramDiff($request),
            'treatment_choices' => $this->treatmentDiff(),
            'can' => ['approve' => $canReview, 'reject' => $canReview],
        ];
    }

    /** @return array{before: list<string>, after: list<string>}|null nama salinan sebelum dan sesudah; null bila pilihan tidak diusulkan */
    private function treatmentDiff(): ?array
    {
        if (! array_key_exists(TreatmentChoices::FIELD, $this->proposed_values)) {
            return null;
        }

        return [
            'before' => array_column($this->before_values[TreatmentChoices::FIELD], 'treatment_name'),
            'after' => array_column($this->proposed_values[TreatmentChoices::FIELD], 'treatment_name'),
        ];
    }

    /**
     * D-178: diff odontogram berlabel untuk dokter; label kondisi dimuat sekali per request HTTP agar query tidak bertambah per item.
     *
     * @return array{before: list<array<string, mixed>>, after: list<array<string, mixed>>}|null
     */
    private function odontogramDiff(Request $request): ?array
    {
        if (! array_key_exists(MedicalRecordField::Odontogram->value, $this->proposed_values)) {
            return null;
        }

        $labels = $request->attributes->get('tooth_condition_labels');
        if ($labels === null) {
            $labels = ToothCondition::query()->pluck('label', 'id')->all();
            $request->attributes->set('tooth_condition_labels', $labels);
        }
        $present = fn (array $entries): array => array_values(array_map(fn (array $entry): array => [
            'tooth_number' => $entry['tooth_number'], 'surface' => $entry['surface'],
            'surface_label' => OdontogramEntries::surfaceLabel($entry['surface']),
            'condition_label' => $labels[$entry['tooth_condition_id']], 'note' => $entry['note'],
        ], $entries));

        return [
            'before' => $present($this->before_values[MedicalRecordField::Odontogram->value] ?? []),
            'after' => $present($this->proposed_values[MedicalRecordField::Odontogram->value]),
        ];
    }
}
