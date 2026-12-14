<?php

namespace App\Actions\MedicalRecords;

use App\Enums\MedicalRecordField;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateMedicalRecordVisibility
{
    /**
     * Mengatur satu field catatan agar terlihat atau tersembunyi bagi pasien [D-25, D-181]. Perubahan = upsert nilai baris,
     * tidak pernah menghapus baris (03-data-model.md §Hapus permanen). Nilai efektif yang sudah sama: tanpa tulis dan tanpa audit.
     * Mengembalikan Visit dengan relasi `patient` untuk toast.
     */
    public function handle(Visit $visit, MedicalRecordField $field, bool $visible, User $actor): Visit
    {
        return DB::transaction(function () use ($visit, $field, $visible, $actor): Visit {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateVisibility', $currentVisit);
            if ($field === MedicalRecordField::InternalNote) {
                throw ValidationException::withMessages(['field' => trans('medical-records.visibility_internal_note')]);
            }

            $record = MedicalRecord::query()->where('visit_id', $currentVisit->id)->lockForUpdate()->first();
            if ($record === null) {
                throw ValidationException::withMessages(['field' => trans('medical-records.visibility_record_unavailable')]);
            }

            $method = Gate::forUser($actor)->allows('actsAsAssistant', $currentVisit)
                ? ['method' => 'delegation', ...$this->delegationContext($currentVisit, $actor)]
                : ['method' => 'direct'];
            $row = MedicalRecordVisibility::query()->where('medical_record_id', $record->id)->where('field_key', $field->value)->lockForUpdate()->first();
            $old = $row->is_visible_to_patient ?? $field->isVisibleToPatientByDefault();

            if ($old !== $visible) {
                $row ??= new MedicalRecordVisibility(['medical_record_id' => $record->id, 'field_key' => $field]);
                $row->is_visible_to_patient = $visible;
                $row->changedByUser()->associate($actor);
                $row->save();
                activity('medical-records')->causedBy($actor)->performedOn($record)->withProperties([
                    'field' => $field->value, 'old' => $old, 'new' => $visible, ...$method,
                ])->log('update_medical_record_visibility');
            }

            return $currentVisit->load('patient');
        });
    }

    /**
     * D-25: delegasi dibaca ulang dengan kunci setelah kunci kunjungan; hanya delegasi berlaku ber-izin tampilan.
     *
     * @return array{delegation_ids: list<int>, giver_user_id: int}
     */
    private function delegationContext(Visit $visit, User $actor): array
    {
        $delegations = MedicalEditDelegation::query()->effectiveFor($actor->id, $visit->doctor_id, $visit->branch_id)
            ->where('can_manage_visibility', true)->orderBy('id')->lockForUpdate()->get();
        if ($delegations->isEmpty()) {
            throw new AuthorizationException;
        }

        return [
            'delegation_ids' => array_values($delegations->map(fn (MedicalEditDelegation $delegation): int => $delegation->id)->all()),
            'giver_user_id' => $visit->doctor()->firstOrFail()->user_id,
        ];
    }
}
