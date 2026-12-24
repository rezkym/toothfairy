<?php

namespace App\Http\Resources;

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\Visit;
use App\Support\MedicalRecordVisibilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Props tab Visibilitas `staff/visits/show` [D-182]; whitelist: tanpa `internal_note` dan tanpa ID teknis.
 *
 * @mixin Visit
 */
class StaffVisibilityResource extends JsonResource
{
    /** @return array{fields: list<array{key: string, label: string, is_visible_to_patient: bool}>, can_update: bool, record_exists: bool, request_permission_url: string|null, is_read_only_viewer: bool} */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $record = MedicalRecord::query()->where('visit_id', $this->id)->first();
        $visible = MedicalRecordVisibilities::for($record);

        $fields = [];
        foreach (MedicalRecordField::cases() as $field) {
            if ($field === MedicalRecordField::InternalNote) {
                continue;
            }
            $fields[] = ['key' => $field->value, 'label' => $field->label(), 'is_visible_to_patient' => $visible[$field->value]];
        }

        $canUpdate = $user->can('updateVisibility', $this->resource);
        // D-173: halaman tujuan hanya terbuka bagi asisten ber-`medical-records.request-change`, dan prefill hanya untuk pasangan
        // dokter-cabang assignment aktif asisten itu (= canOperatePractice).
        $mayRequest = ! $canUpdate && ! $user->hasRole('superadmin') && $user->hasRole('assistant') && $user->can('medical-records.request-change')
            && $user->canOperatePractice($this->doctor, $this->branch);

        return [
            'fields' => $fields, 'can_update' => $canUpdate, 'record_exists' => $record !== null,
            'request_permission_url' => $mayRequest ? route('staff.delegations.index', [
                'request_doctor_id' => $this->doctor_id, 'request_branch_id' => $this->branch_id, 'request_can_manage_visibility' => 1,
            ], false) : null,
            'is_read_only_viewer' => $user->readsAllClinicalRecords(),
        ];
    }
}
