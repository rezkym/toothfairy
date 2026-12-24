<?php

namespace App\Http\Resources;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\Visit;
use App\Support\MedicalRecordVisibilities;
use App\Support\TreatmentChoices;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/**
 * Flag dan data wizard pemeriksaan di JSON detail kalender (D-308, D-312 U2/U3): mode simpan, daftar field langsung dan
 * lewat permintaan perubahan, serta isi catatan untuk prefill. Tanpa `internal_note` dan `odontogram` di mana pun.
 */
class CalendarWizardResource extends JsonResource
{
    /** @param bool $mayReceiveContent `VisitPolicy::view` dan bukan pembaca semua rekam medis; dihitung sekali oleh pemanggil. */
    public function __construct(private readonly ?Visit $visit, private readonly bool $mayReceiveContent)
    {
        parent::__construct($visit);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->visit === null) {
            return $this->inactive('no_visit');
        }
        if (! $this->mayReceiveContent) {
            return $this->inactive('forbidden');
        }

        $user = $request->user();
        $visit = $this->visit;
        $record = MedicalRecord::query()->where('visit_id', $visit->id)->first();
        $canRequest = $user->can('create', [MedicalChangeRequest::class, $visit]);
        [$mode, $direct] = $this->directFields($request, $visit);
        $requestFields = match (true) {
            $mode === 'direct' => $canRequest ? array_values(array_diff(SaveMedicalRecord::DELEGABLE_FIELDS, $direct)) : [],
            $record !== null && $canRequest => SaveMedicalRecord::DELEGABLE_FIELDS,
            default => [],
        };
        $mode = match (true) {
            $mode === 'direct' => 'direct',
            $requestFields !== [] => 'request_change',
            default => 'unavailable',
        };
        $canManageFiles = $user->can('manageMedicalFiles', $visit);
        $texts = $this->texts($record);
        $choices = TreatmentChoices::forScreen($record);
        // D-1029: daftar tindakan hanya bila bagian Tindakan boleh diisi atau diajukan.
        $offersTreatments = in_array(MedicalRecordField::Treatment->value, [...$direct, ...$requestFields], true);

        return [
            'active' => true, 'reason' => null, 'mode' => $mode,
            'direct_fields' => $direct, 'request_fields' => $requestFields,
            'can_manage_visibility' => $user->can('updateVisibility', $visit), 'can_manage_files' => $canManageFiles,
            'has_record' => $record !== null,
            'has_content' => $choices !== [] || array_filter($texts, fn (?string $value): bool => $value !== null && $value !== '') !== [],
            'record' => [...$texts, TreatmentChoices::FIELD => $choices],
            'record_version' => $record->version ?? 0,
            'treatment_options' => $offersTreatments ? TreatmentChoices::options($visit->branch_id) : [],
            'fields' => $this->fields($record),
            'files' => $canManageFiles ? StaffMedicalFileResource::listFor(Visit::query()->whereKey($visit->id), $request) : [],
        ];
    }

    /**
     * Field yang disimpan langsung (D-308): `VisitPolicy::updateMedicalRecord` mengizinkan, lalu gabungan `allowed_fields`
     * delegasi berlaku dengan `DELEGABLE_FIELDS` (dokter pemilik: semua); urutan mengikuti `DELEGABLE_FIELDS`.
     *
     * @return array{0: string|null, 1: list<string>}
     */
    private function directFields(Request $request, Visit $visit): array
    {
        $user = $request->user();
        if (! $user->can('updateMedicalRecord', $visit)) {
            return [null, []];
        }
        if ($user->hasRole('doctor')) {
            return ['direct', SaveMedicalRecord::DELEGABLE_FIELDS];
        }
        $allowed = MedicalEditDelegation::query()->effectiveFor($user->id, $visit->doctor_id, $visit->branch_id)->get()
            ->flatMap(fn (MedicalEditDelegation $delegation): array => $delegation->allowed_fields)->all();

        return ['direct', array_values(array_intersect(SaveMedicalRecord::DELEGABLE_FIELDS, $allowed))];
    }

    /** @return array<string, string|null> tujuh field teks catatan saat ini; semua null bila catatan belum ada */
    private function texts(?MedicalRecord $record): array
    {
        return collect(SaveMedicalRecord::DELEGABLE_FIELDS)->mapWithKeys(fn (string $field): array => [$field => $record?->{$field}])->all();
    }

    /** @return list<array{key: string, label: string, is_visible_to_patient: bool}> */
    private function fields(?MedicalRecord $record): array
    {
        $visible = MedicalRecordVisibilities::for($record);

        return array_map(fn (string $key): array => [
            'key' => $key, 'label' => MedicalRecordField::from($key)->label(), 'is_visible_to_patient' => $visible[$key],
        ], SaveMedicalRecord::DELEGABLE_FIELDS);
    }

    /** @return array<string, mixed> */
    private function inactive(string $reason): array
    {
        return [
            'active' => false, 'reason' => Lang::string("queue.calendar.wizard_reason.{$reason}"), 'mode' => null,
            'direct_fields' => [], 'request_fields' => [], 'can_manage_visibility' => false, 'can_manage_files' => false,
            'has_record' => false, 'has_content' => false, 'record' => null, 'record_version' => 0, 'treatment_options' => [], 'fields' => [], 'files' => [],
        ];
    }
}
