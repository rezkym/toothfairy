<?php

namespace App\Actions\Assistants;

use App\Enums\DelegationRequestStatus;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Notifications\DelegationRequestReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class RejectMedicalEditDelegationRequest
{
    public function handle(MedicalEditDelegationRequest $request, User $actor, string $reviewNote): MedicalEditDelegationRequest
    {
        return DB::transaction(function () use ($request, $actor, $reviewNote): MedicalEditDelegationRequest {
            $current = MedicalEditDelegationRequest::query()->with(['doctor', 'assistantUser'])->lockForUpdate()->findOrFail($request->id);
            Gate::forUser($actor)->authorize('reject', $current);
            $current->ensurePending();
            Validator::make(['review_note' => $reviewNote], ['review_note' => ['required', 'string']])->validate();
            $current->update([
                'status' => DelegationRequestStatus::Rejected, 'review_note' => $reviewNote,
                'reviewed_by_user_id' => $actor->id, 'reviewed_at' => now(),
            ]);
            activity('medical-edit-rights')->causedBy($actor)->performedOn($current)->withProperties($current->accessAuditProperties(DelegationRequestStatus::Pending))
                ->log('reject_medical_edit_delegation_request');
            $recipient = $current->assistantUser;
            $notification = new DelegationRequestReviewed($current);
            DB::afterCommit(fn () => $recipient->notify($notification));

            return $current;
        });
    }
}
