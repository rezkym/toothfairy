<?php

namespace App\Http\Resources;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\MedicalRecord;
use App\Models\Visit;
use App\Support\TreatmentChoices;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu kunjungan di riwayat panel kalender (D-311 (3)): tanpa `internal_note` dan tanpa NIK/HP; bagian catatan tidak disaring
 * `is_visible_to_patient` (itu untuk portal pasien). `visit_url` selalu ada: kunjungan sudah dibatasi `clinicallyViewableBy`,
 * padanan `VisitPolicy::view` (tanpa perluasan "pernah menangani" milik dokter), sehingga Policy per baris tidak perlu dipanggil.
 *
 * @mixin Visit
 */
class CalendarVisitHistoryResource extends JsonResource
{
    /** @param MedicalRecord|null $record catatan kunjungan ini (dimuat sekali untuk seluruh daftar oleh pemanggil) */
    public function __construct(Visit $visit, private readonly ?MedicalRecord $record)
    {
        parent::__construct($visit);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $record = $this->record;

        return [
            'id' => $this->id, 'started_at' => $this->started_at->toISOString(),
            'doctor_name' => $this->doctor->display_name, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'visit_url' => route('staff.visits.show', $this->resource, absolute: false),
            'record' => $record === null ? null : [
                ...collect(SaveMedicalRecord::DELEGABLE_FIELDS)->mapWithKeys(fn (string $field): array => [$field => $record->{$field}])->all(),
                TreatmentChoices::FIELD => TreatmentChoices::forScreen($record),
            ],
        ];
    }
}
