<?php

namespace App\Actions\Assistants;

use App\Enums\DelegationRequestStatus;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Notifications\DelegationRequestReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveMedicalEditDelegationRequest
{
    public function __construct(private readonly GrantMedicalEditDelegation $grantMedicalEditDelegation) {}

    public function handle(MedicalEditDelegationRequest $request, User $actor): MedicalEditDelegationRequest
    {
        return DB::transaction(function () use ($request, $actor): MedicalEditDelegationRequest {
            $current = MedicalEditDelegationRequest::query()->with(['doctor', 'assistantUser'])->lockForUpdate()->findOrFail($request->id);
            Gate::forUser($actor)->authorize('approve', $current);
            $current->ensurePending();
            $current->ensureFutureValidity();

            $delegation = $this->grantRequestedDelegation($current, $actor);
            // D-38: kunci assignment di Grant dapat menunggu hingga melewati masa berlaku; seluruh grant ikut rollback.
            $current->ensureFutureValidity();
            $current->update([
                'status' => DelegationRequestStatus::Approved, 'medical_edit_delegation_id' => $delegation->id,
                'reviewed_by_user_id' => $actor->id, 'reviewed_at' => now(),
            ]);
            activity('medical-edit-rights')->causedBy($actor)->performedOn($current)->withProperties($current->accessAuditProperties(DelegationRequestStatus::Pending))
                ->log('approve_medical_edit_delegation_request');
            $recipient = $current->assistantUser;
            $notification = new DelegationRequestReviewed($current);
            DB::afterCommit(fn () => $recipient->notify($notification));

            return $current;
        });
    }

    private function grantRequestedDelegation(MedicalEditDelegationRequest $request, User $actor): MedicalEditDelegation
    {
        try {
            // D-172: Grant mengunci dan memeriksa ulang assignment/praktik serta menulis audit aslinya dalam transaksi ini.
            return $this->grantMedicalEditDelegation->handle([
                'assistant_user_id' => $request->assistant_user_id, 'branch_id' => $request->branch_id,
                'allowed_fields' => $request->requested_fields, 'can_manage_visibility' => $request->can_manage_visibility,
                'valid_until' => $request->requested_valid_until->toISOString(),
            ], $actor);
        } catch (ValidationException $exception) {
            if (! array_key_exists('assistant_user_id', $exception->errors())) {
                throw $exception;
            }

            throw ValidationException::withMessages(['delegation_request' => trans('delegations.review_assignment_unavailable')]);
        }
    }
}
