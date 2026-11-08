<?php

namespace App\Actions\Assistants;

use App\Enums\InviteStatus;
use App\Models\DoctorAssistantInvite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeAssistantInvite
{
    public function handle(DoctorAssistantInvite $invite, User $actor): DoctorAssistantInvite
    {
        return DB::transaction(function () use ($invite, $actor): DoctorAssistantInvite {
            $lockedInvite = DoctorAssistantInvite::query()->lockForUpdate()->findOrFail($invite->id);
            if ($lockedInvite->status !== InviteStatus::Pending || $lockedInvite->expires_at->lessThanOrEqualTo(now())
                || $lockedInvite->used_count >= $lockedInvite->max_uses) {
                throw ValidationException::withMessages(['invite' => trans('assistants.unavailable_invite')]);
            }
            $before = $lockedInvite->status;
            $lockedInvite->update(['status' => InviteStatus::Revoked]);
            activity('access')->causedBy($actor)->performedOn($lockedInvite)->withProperties([
                'giver_user_id' => $lockedInvite->created_by_user_id, 'receiver_user_id' => null,
                'scope' => ['doctor_id' => $lockedInvite->doctor_id, 'branch_id' => $lockedInvite->branch_id, 'invite_id' => $lockedInvite->id, 'assignment_id' => null],
                'before' => ['status' => $before->value], 'after' => ['status' => $lockedInvite->status->value],
            ])->log('revoke_assistant_invite');

            return $lockedInvite;
        });
    }
}
