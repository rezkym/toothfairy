<?php

namespace App\Actions\Patients;

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Tautkan pasien offline ke akun hanya atas konfirmasi petugas; tidak pernah otomatis dari kesamaan HP [AUTH-12, OQ-12 terbuka]. */
class LinkPatientToAccount extends AssignsPatientAccount
{
    public function handle(Patient $patient, User $targetAccount, FamilyRelationship $relationship, User $actor): Patient
    {
        return $this->assign($patient, $targetAccount, $relationship, $actor, 'linkAccountForStaff', 'link_patient_to_account');
    }

    protected function guardPatient(Patient $patient, User $targetAccount): void
    {
        if ($patient->account_user_id !== null) {
            throw ValidationException::withMessages(['account_user_id' => trans('patients.link_requires_offline')]);
        }
    }
}
