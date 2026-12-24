<?php

namespace App\Http\Resources;

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Visit;
use App\Support\MedicalRecordVisibilities;
use App\Support\OdontogramEntries;
use App\Support\TreatmentChoices;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kunjungan untuk pasien (B9, DL-32): whitelist tanpa `internal_note`, hanya field dan odontogram yang terlihat [D-181].
 * Pemanggil memuat relasi `patient`, `doctor`, dan `branch`.
 *
 * @mixin Visit
 */
class PatientVisitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $record = MedicalRecord::query()->where('visit_id', $this->id)->first();
        $visible = MedicalRecordVisibilities::for($record);
        $fields = [];
        foreach (MedicalRecordField::cases() as $field) {
            if ($record === null || in_array($field, [MedicalRecordField::Odontogram, MedicalRecordField::InternalNote], true) || ! $visible[$field->value]) {
                continue;
            }
            $item = ['key' => $field->value, 'label' => $field->label(), 'value' => $record->{$field->value}];
            // D-1029: pasien hanya menerima nama pilihan, dan hanya di butir Tindakan yang terlihat.
            if ($field === MedicalRecordField::Treatment) {
                $item[TreatmentChoices::FIELD] = array_column(TreatmentChoices::forScreen($record), 'name');
            }
            $fields[] = $item;
        }

        return [
            'id' => $this->id, 'patient_name' => $this->patient->name, 'doctor_name' => $this->doctor->display_name,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'started_at' => $this->started_at->toISOString(),
            'fields' => $fields,
            'odontogram' => $record !== null && $visible[MedicalRecordField::Odontogram->value] ? ['entries' => $this->odontogramEntries()] : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function odontogramEntries(): array
    {
        return array_values($this->resource->odontogramEntries()->with('toothCondition')->get()
            ->sort(fn (OdontogramEntry $a, OdontogramEntry $b): int => OdontogramEntries::sortKey($a->tooth_number, $a->surface?->value)
                <=> OdontogramEntries::sortKey($b->tooth_number, $b->surface?->value))
            ->map(fn (OdontogramEntry $entry): array => [
                'tooth_number' => $entry->tooth_number, 'surface' => $entry->surface?->value,
                'surface_label' => OdontogramEntries::surfaceLabel($entry->surface?->value),
                // `condition_code`/`symbol` untuk singkatan grafik yang sama dengan staf (D-180 b, domains/07-odontogram/spec.md §6.7) [D-192 d2];
                // `color` klinik untuk garis tombol gigi + kotak legenda [D-220 (7), D-228 f].
                'condition_label' => $entry->toothCondition->label, 'condition_code' => $entry->toothCondition->code,
                'symbol' => $entry->toothCondition->symbol, 'color' => $entry->toothCondition->color, 'note' => $entry->note,
            ])->all());
    }
}
