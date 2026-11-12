<?php

namespace App\Http\Resources;

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Visit */
class StaffMedicalRecordResource extends JsonResource
{
    /** @return array{medicalRecord: array<string, mixed>, fields: list<array<string, mixed>>, can: array{update_medical_record: bool}} */
    public function toArray(Request $request): array
    {
        $record = MedicalRecord::query()->where('visit_id', $this->id)->with('visibilities')->first();
        $overrides = $record?->visibilities->mapWithKeys(fn ($row) => [$row->field_key->value => $row->is_visible_to_patient]);
        $keys = array_filter(MedicalRecordField::cases(), fn (MedicalRecordField $field) => $field !== MedicalRecordField::Odontogram);

        $medicalRecord = [];
        $fields = [];
        foreach ($keys as $field) {
            $medicalRecord[$field->value] = $record?->{$field->value};
            $fields[] = [
                'key' => $field->value, 'label' => $field->label(),
                // internal_note tidak pernah terlihat pasien (03 §4 butir 4), walau ada override.
                'is_visible_to_patient' => $field !== MedicalRecordField::InternalNote
                    && ($overrides?->get($field->value) ?? $field->isVisibleToPatientByDefault()),
            ];
        }
        $medicalRecord['version'] = $record?->version;

        return [
            'medicalRecord' => $medicalRecord, 'fields' => $fields,
            'can' => ['update_medical_record' => $request->user()->can('updateMedicalRecord', $this->resource)],
        ];
    }
}
