<?php

namespace App\Actions\Assistants;

use App\Enums\DelegationStatus;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeMedicalEditDelegation
{
    public function handle(MedicalEditDelegation $delegation, User $actor): MedicalEditDelegation
    {
        return DB::transaction(function () use ($delegation, $actor): MedicalEditDelegation {
            $lockedDelegation = MedicalEditDelegation::query()->with(['doctor', 'assistantUser'])->lockForUpdate()->findOrFail($delegation->id);
            if ($lockedDelegation->status === DelegationStatus::Revoked) {
                throw ValidationException::withMessages(['delegation' => trans('delegations.already_revoked')]);
            }
            $before = ['status' => $lockedDelegation->status->value, 'revoked_at' => $lockedDelegation->revoked_at?->toISOString()];
            $lockedDelegation->update(['status' => DelegationStatus::Revoked, 'revoked_at' => now()]);
            // Kedaluwarsa tetap boleh dicabut (D-86); bentuk sama dengan pencabutan lewat assignment, tanpa assignment_id.
            activity('medical-edit-rights')->causedBy($actor)->performedOn($lockedDelegation)->withProperties([
                'giver_user_id' => $lockedDelegation->doctor->user_id, 'receiver_user_id' => $lockedDelegation->assistant_user_id,
                'scope' => ['doctor_id' => $lockedDelegation->doctor_id, 'branch_id' => $lockedDelegation->branch_id, 'delegation_id' => $lockedDelegation->id],
                'before' => $before,
                'after' => ['status' => $lockedDelegation->status->value, 'revoked_at' => $lockedDelegation->revoked_at?->toISOString()],
            ])->log('revoke_medical_edit_delegation');

            return $lockedDelegation;
        });
    }
}
