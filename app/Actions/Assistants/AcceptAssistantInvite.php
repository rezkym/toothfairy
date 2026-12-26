<?php

namespace App\Actions\Assistants;

use App\Enums\AssignmentStatus;
use App\Enums\InviteStatus;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcceptAssistantInvite
{
    public function handle(string $code, User $actor): DoctorAssistantAssignment
    {
        return DB::transaction(function () use ($code, $actor): DoctorAssistantAssignment {
            $invite = DoctorAssistantInvite::query()->where('code_hash', hash('sha256', strtoupper(trim($code))))->lockForUpdate()->first();
            $this->ensureAvailable($invite);
            $this->lockPractice($invite);

            $assignment = DoctorAssistantAssignment::query()->where('doctor_id', $invite->doctor_id)
                ->where('branch_id', $invite->branch_id)->where('assistant_user_id', $actor->id)->lockForUpdate()->first();
            if ($assignment && $assignment->status !== AssignmentStatus::Revoked) {
                throw ValidationException::withMessages(['code' => trans('assistants.existing_assignment')]);
            }
            $before = $this->auditState($invite, $assignment);
            $assignment = $this->saveAssignment($invite, $actor, $assignment);
            $invite->update(['status' => InviteStatus::Accepted, 'used_count' => $invite->used_count + 1]);
            $this->recordAcceptance($invite, $assignment, $actor, $before);

            return $assignment;
        });
    }

    /** @phpstan-assert DoctorAssistantInvite $invite */
    private function ensureAvailable(?DoctorAssistantInvite $invite): void
    {
        if (! $invite || $invite->status !== InviteStatus::Pending || $invite->expires_at->lessThanOrEqualTo(now())
            || $invite->used_count >= $invite->max_uses) {
            throw ValidationException::withMessages(['code' => trans('assistants.invalid_code')]);
        }
    }

    private function lockPractice(DoctorAssistantInvite $invite): void
    {
        // D-1065: ikuti urutan ubah cabang agar kunci praktik tidak menahan pemegang kunci dokter.
        $doctor = Doctor::query()->sharedLock()->findOrFail($invite->doctor_id);
        // Kunci pasangan praktik juga menyerialkan dua kode berbeda bagi asisten yang sama.
        $practice = DoctorBranch::query()->where('doctor_id', $invite->doctor_id)->where('branch_id', $invite->branch_id)->lockForUpdate()->first();
        if (! $practice?->is_active || ! $doctor->is_active
            || ! $practice->branch()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['code' => trans('assistants.invalid_code')]);
        }
    }

    private function saveAssignment(DoctorAssistantInvite $invite, User $actor, ?DoctorAssistantAssignment $assignment): DoctorAssistantAssignment
    {
        $assignment ??= new DoctorAssistantAssignment([
            'doctor_id' => $invite->doctor_id, 'branch_id' => $invite->branch_id, 'assistant_user_id' => $actor->id,
        ]);
        $assignment->fill([
            'doctor_assistant_invite_id' => $invite->id, 'status' => AssignmentStatus::PendingConfiguration,
            'configured_at' => null, 'revoked_at' => null,
        ])->save();

        return $assignment;
    }

    /** @return array{status: string, assignment_status: ?string, configured_at: ?string, revoked_at: ?string} */
    private function auditState(DoctorAssistantInvite $invite, ?DoctorAssistantAssignment $assignment): array
    {
        return [
            'status' => $invite->status->value, 'assignment_status' => $assignment?->status->value,
            'configured_at' => $assignment?->configured_at?->toISOString(), 'revoked_at' => $assignment?->revoked_at?->toISOString(),
        ];
    }

    /** @param array{status: string, assignment_status: ?string, configured_at: ?string, revoked_at: ?string} $before */
    private function recordAcceptance(DoctorAssistantInvite $invite, DoctorAssistantAssignment $assignment, User $actor, array $before): void
    {
        activity('access')->causedBy($actor)->performedOn($invite)->withProperties([
            'giver_user_id' => $invite->created_by_user_id, 'receiver_user_id' => $actor->id,
            'scope' => ['doctor_id' => $invite->doctor_id, 'branch_id' => $invite->branch_id, 'invite_id' => $invite->id, 'assignment_id' => $assignment->id],
            'before' => $before, 'after' => $this->auditState($invite, $assignment),
        ])->log('accept_assistant_invite');
    }
}
