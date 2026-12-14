<?php

namespace App\Actions\Assistants;

use App\Enums\AssignmentStatus;
use App\Enums\DelegationStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GrantMedicalEditDelegation
{
    /** @param array{assistant_user_id: int, branch_id: int, allowed_fields: array<mixed>, can_manage_visibility: bool, valid_until: string} $attributes */
    public function handle(array $attributes, User $actor): MedicalEditDelegation
    {
        return DB::transaction(function () use ($attributes, $actor): MedicalEditDelegation {
            $doctor = $actor->doctor()->firstOrFail();
            $assistant = User::query()->find($attributes['assistant_user_id']);
            $branch = Branch::query()->find($attributes['branch_id']);
            // Dikunci agar pencabutan assignment yang bersamaan menunggu (D-86); pesan generik agar ID user tidak bisa diintip.
            $hasActiveAssignment = $assistant !== null && $branch !== null && DoctorAssistantAssignment::query()
                ->where('doctor_id', $doctor->id)->where('assistant_user_id', $assistant->id)->where('branch_id', $branch->id)
                ->where('status', AssignmentStatus::Active)->lockForUpdate()->exists();
            if (! $hasActiveAssignment || ! $assistant->canOperatePractice($doctor, $branch)) {
                throw ValidationException::withMessages(['assistant_user_id' => trans('delegations.assistant_unavailable')]);
            }

            $delegation = MedicalEditDelegation::query()->create([
                'doctor_id' => $doctor->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $branch->id,
                'allowed_fields' => $attributes['allowed_fields'], 'can_manage_visibility' => $attributes['can_manage_visibility'],
                'valid_until' => Date::parse($attributes['valid_until'])->utc(), 'status' => DelegationStatus::Active,
            ]);
            activity('medical-edit-rights')->causedBy($actor)->performedOn($delegation)->withProperties([
                'giver_user_id' => $actor->id, 'receiver_user_id' => $assistant->id,
                'scope' => ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'delegation_id' => $delegation->id],
                'before' => ['status' => null],
                'after' => [
                    'status' => $delegation->status->value, 'allowed_fields' => $delegation->allowed_fields,
                    'can_manage_visibility' => $delegation->can_manage_visibility, 'valid_until' => $delegation->valid_until->toISOString(),
                ],
            ])->log('grant_medical_edit_delegation');

            return $delegation->setRelation('assistantUser', $assistant);
        });
    }
}
