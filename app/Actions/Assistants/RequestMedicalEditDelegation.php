<?php

namespace App\Actions\Assistants;

use App\Enums\AssignmentStatus;
use App\Enums\DelegationRequestStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Notifications\DelegationRequestSubmitted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RequestMedicalEditDelegation
{
    /** @param array{doctor_id: int, branch_id: int, requested_fields: array<mixed>, requested_valid_until: string, can_manage_visibility: bool, reason: string} $attributes */
    public function handle(array $attributes, User $actor): MedicalEditDelegationRequest
    {
        return DB::transaction(function () use ($attributes, $actor): MedicalEditDelegationRequest {
            Gate::forUser($actor)->authorize('create', MedicalEditDelegationRequest::class);
            $doctor = Doctor::query()->with('user')->find($attributes['doctor_id']);
            $branch = Branch::query()->find($attributes['branch_id']);
            $hasActiveAssignment = $doctor !== null && $branch !== null && DoctorAssistantAssignment::query()
                ->where('doctor_id', $doctor->id)->where('assistant_user_id', $actor->id)->where('branch_id', $branch->id)
                ->where('status', AssignmentStatus::Active)->lockForUpdate()->exists();
            if (! $hasActiveAssignment || ! $actor->canOperatePractice($doctor, $branch)) {
                throw ValidationException::withMessages(['doctor_id' => trans('delegations.request_assignment_unavailable')]);
            }

            // D-505/D-598: dicek setelah kunci penugasan, sehingga dua pengajuan bersamaan tidak lolos keduanya.
            $hasPendingRequest = MedicalEditDelegationRequest::query()->pending()
                ->where('doctor_id', $doctor->id)->where('assistant_user_id', $actor->id)->where('branch_id', $branch->id)
                ->lockForUpdate()->exists();
            if ($hasPendingRequest) {
                throw ValidationException::withMessages(['doctor_id' => trans('delegations.request_pending_exists')]);
            }

            $request = new MedicalEditDelegationRequest([
                'doctor_id' => $doctor->id, 'assistant_user_id' => $actor->id, 'branch_id' => $branch->id,
                'requested_fields' => $attributes['requested_fields'], 'requested_valid_until' => Date::parse($attributes['requested_valid_until'])->utc(),
                'can_manage_visibility' => $attributes['can_manage_visibility'], 'reason' => $attributes['reason'],
                'status' => DelegationRequestStatus::Pending,
            ]);
            $request->setRelation('doctor', $doctor)->setRelation('assistantUser', $actor);
            $request->ensureFutureValidity();
            $request->save();
            activity('medical-edit-rights')->causedBy($actor)->performedOn($request)->withProperties($request->accessAuditProperties(null))
                ->log('request_medical_edit_delegation');
            $recipient = $doctor->user;
            $notification = new DelegationRequestSubmitted($request);
            DB::afterCommit(fn () => $recipient->notify($notification));

            return $request;
        });
    }
}
