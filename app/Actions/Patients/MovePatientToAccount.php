<?php

namespace App\Actions\Patients;

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class MovePatientToAccount extends AssignsPatientAccount
{
    public function handle(Patient $patient, User $targetAccount, string $reason, FamilyRelationship $relationship, User $actor): Patient
    {
        return $this->assign($patient, $targetAccount, $relationship, $actor, 'moveAccountForStaff', 'move_patient_to_account', ['reason' => $this->requiredReason($reason)]);
    }

    protected function guardPatient(Patient $patient, User $targetAccount): void
    {
        if ($patient->account_user_id === null) {
            throw ValidationException::withMessages(['account_user_id' => trans('patients.move_requires_account')]);
        }
        if ($patient->account_user_id === $targetAccount->id) {
            throw ValidationException::withMessages(['account_user_id' => trans('patients.already_in_account')]);
        }
    }
}
