<?php

namespace App\Http\Resources;

use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\Visit;
use App\Support\MedicalRecordVisibilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Visit */
class StaffMedicalRecordResource extends JsonResource
{
    /** @return array{medicalRecord: array<string, mixed>, fields: list<array<string, mixed>>, can: array{update_medical_record: bool, request_change: bool}, latestChangeRequest: array{id: int, status: string, status_label: string}|null} */
    public function toArray(Request $request): array
    {
        $record = MedicalRecord::query()->where('visit_id', $this->id)->first();
        $visible = MedicalRecordVisibilities::for($record);
        // D-191 (b4): dokter lain membaca riwayat tanpa catatan internal; key tetap ada dengan nilai null (asisten dalam scope tetap membaca, D-167).
        $hideInternalNote = $request->user()->can('readsAsOtherDoctor', $this->resource);
        $keys = array_filter(MedicalRecordField::cases(), fn (MedicalRecordField $field) => $field !== MedicalRecordField::Odontogram);

        $medicalRecord = [];
        $fields = [];
        foreach ($keys as $field) {
            $medicalRecord[$field->value] = $hideInternalNote && $field === MedicalRecordField::InternalNote ? null : $record?->{$field->value};
            $fields[] = [
                'key' => $field->value, 'label' => $field->label(),
                'is_visible_to_patient' => $visible[$field->value],
            ];
        }
        $medicalRecord['version'] = $record?->version;

        $canRequestChange = $request->user()->can('create', [MedicalChangeRequest::class, $this->resource]);
        $latest = $record && $request->user()->hasRole('assistant') && ! $request->user()->can('reviewAny', MedicalChangeRequest::class)
            ? MedicalChangeRequest::query()->where('medical_record_id', $record->id)->where('requested_by_user_id', $request->user()->id)
                ->orderByDesc('created_at')->orderByDesc('id')->first() : null;

        return [
            'medicalRecord' => $medicalRecord, 'fields' => $fields,
            'can' => [
                'update_medical_record' => $request->user()->can('updateMedicalRecord', $this->resource),
                'request_change' => $record !== null && $canRequestChange,
            ],
            'latestChangeRequest' => $latest ? ['id' => $latest->id, 'status' => $latest->status->value, 'status_label' => $latest->status->label()] : null,
        ];
    }
}
