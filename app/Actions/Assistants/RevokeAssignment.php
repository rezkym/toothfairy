<?php

namespace App\Actions\Assistants;

use App\Enums\AssignmentStatus;
use App\Enums\DelegationStatus;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeAssignment
{
    public function handle(DoctorAssistantAssignment $assignment, User $actor): DoctorAssistantAssignment
    {
        return DB::transaction(function () use ($assignment, $actor): DoctorAssistantAssignment {
            // D-1065: dokter lebih dulu agar audit tidak saling menunggu dengan pengaturan awal.
            $doctor = Doctor::query()->sharedLock()->findOrFail($assignment->doctor_id);
            $lockedAssignment = DoctorAssistantAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $lockedAssignment->setRelation('doctor', $doctor);
            if ($lockedAssignment->status === AssignmentStatus::Revoked) {
                throw ValidationException::withMessages(['assignment' => trans('assistants.assignment_already_revoked')]);
            }
            $before = $this->assignmentState($lockedAssignment);
            $revokedAt = now();
            $lockedAssignment->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => $revokedAt]);
            activity('access')->causedBy($actor)->performedOn($lockedAssignment)->withProperties([
                'giver_user_id' => $lockedAssignment->doctor->user_id,
                'receiver_user_id' => $lockedAssignment->assistant_user_id,
                'scope' => $this->assignmentScope($lockedAssignment),
                'before' => $before, 'after' => $this->assignmentState($lockedAssignment),
            ])->log('revoke_assignment');
            $this->revokeDelegations($lockedAssignment, $actor, $revokedAt);

            return $lockedAssignment;
        });
    }

    private function revokeDelegations(DoctorAssistantAssignment $assignment, User $actor, CarbonImmutable $revokedAt): void
    {
        // D-86: izin lama tidak boleh hidup lagi setelah asisten menerima undangan ulang.
        $delegations = MedicalEditDelegation::query()->where('doctor_id', $assignment->doctor_id)
            ->where('assistant_user_id', $assignment->assistant_user_id)->where('branch_id', $assignment->branch_id)
            ->where('status', DelegationStatus::Active)->orderBy('id')->lockForUpdate()->get();
        foreach ($delegations as $delegation) {
            $before = ['status' => $delegation->status->value, 'revoked_at' => $delegation->revoked_at?->toISOString()];
            $delegation->update(['status' => DelegationStatus::Revoked, 'revoked_at' => $revokedAt]);
            activity('medical-edit-rights')->causedBy($actor)->performedOn($delegation)->withProperties([
                'giver_user_id' => $assignment->doctor->user_id, 'receiver_user_id' => $assignment->assistant_user_id,
                'scope' => [...$this->assignmentScope($assignment), 'delegation_id' => $delegation->id],
                'before' => $before, 'after' => ['status' => $delegation->status->value, 'revoked_at' => $revokedAt->toISOString()],
            ])->log('revoke_medical_edit_delegation');
        }
    }

    /** @return array{status: string, configured_at: ?string, revoked_at: ?string} */
    private function assignmentState(DoctorAssistantAssignment $assignment): array
    {
        return [
            'status' => $assignment->status->value, 'configured_at' => $assignment->configured_at?->toISOString(),
            'revoked_at' => $assignment->revoked_at?->toISOString(),
        ];
    }

    /** @return array{doctor_id: int, branch_id: int, assignment_id: int} */
    private function assignmentScope(DoctorAssistantAssignment $assignment): array
    {
        return ['doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id, 'assignment_id' => $assignment->id];
    }
}
