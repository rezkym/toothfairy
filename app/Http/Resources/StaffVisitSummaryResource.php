<?php

namespace App\Http\Resources;

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Visit;
use App\Support\ClinicClock;
use App\Support\OdontogramEntries;
use App\Support\TreatmentChoices;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data PDF ringkasan kunjungan + odontogram untuk keperluan internal [ODONTO-09, D-193]. Whitelist: identitas minimal (tanpa NIK/HP/alamat),
 * delapan field catatan, entri odontogram aktif kunjungan ini saja (tanpa kondisi terakhir kunjungan lain). Untuk dokter lain bagian
 * "Catatan internal" tidak ada sama sekali [D-191 (b4)]; aturannya satu tempat: Policy `readsAsOtherDoctor`.
 *
 * @mixin Visit
 */
class StaffVisitSummaryResource extends JsonResource
{
    /** @return array{patient_name: string, medical_record_number: string, doctor_name: string, branch_name: string, visit_date: string, printed_by: string, printed_at: string, fields: list<array{label: string, value: string|null}>, odontogram: list<array{tooth_number: int, surface_label: string, condition_label: string, note: string|null}>} */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $timezone = $this->branch->timezone;
        $started = ClinicClock::toBranchTimezone(CarbonImmutable::instance($this->started_at), $timezone);
        $printed = ClinicClock::toBranchTimezone(CarbonImmutable::now(), $timezone);
        $record = MedicalRecord::query()->where('visit_id', $this->id)->first();
        $hideInternalNote = $user->can('readsAsOtherDoctor', $this->resource);

        $fields = [];
        foreach (MedicalRecordField::cases() as $field) {
            if ($field === MedicalRecordField::Odontogram || ($hideInternalNote && $field === MedicalRecordField::InternalNote)) {
                continue;
            }
            $value = $record?->{$field->value};
            // Nama pilihan tindakan satu per baris, lalu catatannya; Blade mempertahankan baris barunya.
            if ($field === MedicalRecordField::Treatment) {
                $lines = array_filter([...array_column(TreatmentChoices::forScreen($record), 'name'), $value], filled(...));
                $value = $lines === [] ? null : implode("\n", $lines);
            }
            $fields[] = ['label' => $field->label(), 'value' => $value];
        }

        $entries = $this->resource->odontogramEntries()->with('toothCondition')->get()
            ->sort(fn (OdontogramEntry $a, OdontogramEntry $b): int => OdontogramEntries::sortKey($a->tooth_number, $a->surface?->value)
                <=> OdontogramEntries::sortKey($b->tooth_number, $b->surface?->value));

        return [
            'patient_name' => $this->patient->name,
            'medical_record_number' => $this->patient->medical_record_number,
            'doctor_name' => $this->doctor->display_name,
            'branch_name' => $this->branch->name,
            'visit_date' => $started->translatedFormat('l, j F Y'),
            'printed_by' => $user->name,
            'printed_at' => $printed->translatedFormat('l, j F Y H.i T'),
            'fields' => $fields,
            'odontogram' => array_values($entries->map(fn (OdontogramEntry $entry): array => [
                'tooth_number' => $entry->tooth_number,
                'surface_label' => OdontogramEntries::surfaceLabel($entry->surface?->value),
                'condition_label' => $entry->toothCondition->label,
                'note' => $entry->note,
            ])->all()),
        ];
    }
}
