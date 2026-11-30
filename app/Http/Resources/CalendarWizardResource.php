<?php

namespace App\Http\Resources;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\Visit;
use App\Support\MedicalRecordVisibilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/**
 * Flag dan data wizard pemeriksaan di JSON detail kalender (D-308, D-312 U2/U3): mode simpan, daftar field langsung dan
 * lewat permintaan perubahan, serta isi catatan untuk prefill. Tanpa `internal_note` dan `odontogram` di mana pun.
 */
class CalendarWizardResource extends JsonResource
{
    /** @param bool $canViewVisit hasil `VisitPolicy::view`, dihitung sekali oleh pemanggil (juga dasar `visit_url`). */
    public function __construct(private readonly ?Visit $visit, private readonly bool $canViewVisit)
    {
        parent::__construct($visit);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->visit === null) {
            return $this->inactive('no_visit');
        }
        if (! $this->canViewVisit) {
            return $this->inactive('forbidden');
        }

        $user = $request->user();
        $visit = $this->visit;
        $record = MedicalRecord::query()->where('visit_id', $visit->id)->first();
        $canRequest = $user->can('create', [MedicalChangeRequest::class, $visit]);
        [$mode, $direct] = $this->directFields($request, $visit);
        $request_fields = match (true) {
            $mode === 'direct' => $canRequest ? array_values(array_diff(SaveMedicalRecord::DELEGABLE_FIELDS, $direct)) : [],
            $record !== null && $canRequest => SaveMedicalRecord::DELEGABLE_FIELDS,
            default => [],
        };
        $mode = match (true) {
            $mode === 'direct' => 'direct',
            $request_fields !== [] => 'request_change',
            default => 'unavailable',
        };
        $canManageFiles = $user->can('manageMedicalFiles', $visit);
        $texts = $this->texts($record);

        return [
            'active' => true, 'reason' => null, 'mode' => $mode,
            'direct_fields' => $direct, 'request_fields' => $request_fields,
            'can_manage_visibility' => $user->can('updateVisibility', $visit), 'can_manage_files' => $canManageFiles,
            'has_record' => $record !== null,
            'has_content' => $record !== null && array_filter($texts, fn (?string $value): bool => $value !== null && $value !== '') !== [],
            'record_version' => $record?->version,
            'record' => $texts,
            'fields' => $this->fields($record),
            'latest_change_request' => $this->latestChangeRequest($request, $record),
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

    /**
     * Permintaan terbaru asisten ini pada catatan (pola `StaffMedicalRecordResource`).
     *
     * @return array{id: int, status: string, status_label: string}|null
     */
    private function latestChangeRequest(Request $request, ?MedicalRecord $record): ?array
    {
        $user = $request->user();
        if ($record === null || ! $user->hasRole('assistant') || $user->can('reviewAny', MedicalChangeRequest::class)) {
            return null;
        }
        $latest = MedicalChangeRequest::query()->where('medical_record_id', $record->id)->where('requested_by_user_id', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        return $latest === null ? null : ['id' => $latest->id, 'status' => $latest->status->value, 'status_label' => $latest->status->label()];
    }

    /** @return array<string, mixed> */
    private function inactive(string $reason): array
    {
        return [
            'active' => false, 'reason' => Lang::string("queue.calendar.wizard_reason.{$reason}"), 'mode' => null,
            'direct_fields' => [], 'request_fields' => [], 'can_manage_visibility' => false, 'can_manage_files' => false,
            'has_record' => false, 'has_content' => false, 'record_version' => null, 'record' => null, 'fields' => [],
            'latest_change_request' => null, 'files' => [],
        ];
    }
}
