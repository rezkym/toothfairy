<?php

namespace App\Support;

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;

/**
 * Satu tempat untuk aturan "terlihat pasien": baris `medical_record_visibilities` menimpa default enum [DL-26],
 * dan `internal_note` tidak pernah terlihat walau ada baris [PRD MED-09, D-181].
 */
class MedicalRecordVisibilities
{
    /**
     * Peta semua nilai `MedicalRecordField` ke status terlihat efektif. Tanpa record, semuanya default enum.
     *
     * @return array<string, bool>
     */
    public static function for(?MedicalRecord $record): array
    {
        $overrides = $record === null ? [] : MedicalRecordVisibility::query()
            ->where('medical_record_id', $record->id)->pluck('is_visible_to_patient', 'field_key')->all();

        $visible = [];
        foreach (MedicalRecordField::cases() as $field) {
            $visible[$field->value] = $field !== MedicalRecordField::InternalNote
                && (bool) ($overrides[$field->value] ?? $field->isVisibleToPatientByDefault());
        }

        return $visible;
    }
}
