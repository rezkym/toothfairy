<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\ApproveMedicalEditDelegationRequest;
use App\Actions\Assistants\RejectMedicalEditDelegationRequest;
use App\Actions\Assistants\RequestMedicalEditDelegation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ApproveMedicalEditDelegationRequest as ApproveDelegationRequest;
use App\Http\Requests\Staff\RejectMedicalEditDelegationRequest as RejectDelegationRequest;
use App\Http\Requests\Staff\RequestMedicalEditDelegationRequest;
use App\Models\MedicalEditDelegationRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DelegationRequestController extends Controller
{
    public function store(RequestMedicalEditDelegationRequest $request, RequestMedicalEditDelegation $requestMedicalEditDelegation): RedirectResponse
    {
        $requestMedicalEditDelegation->handle([
            'doctor_id' => $request->integer('doctor_id'), 'branch_id' => $request->integer('branch_id'),
            'requested_fields' => $request->array('requested_fields'), 'requested_valid_until' => $request->string('requested_valid_until')->toString(),
            'can_manage_visibility' => $request->boolean('can_manage_visibility'), 'reason' => $request->string('reason')->toString(),
        ], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('delegations.request_submitted')]);

        return back();
    }

    public function approve(ApproveDelegationRequest $request, MedicalEditDelegationRequest $delegationRequest, ApproveMedicalEditDelegationRequest $approveMedicalEditDelegationRequest): RedirectResponse
    {
        $approved = $approveMedicalEditDelegationRequest->handle($delegationRequest, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('delegations.request_approved', ['name' => $approved->assistantUser->name])]);

        return back();
    }

    public function reject(RejectDelegationRequest $request, MedicalEditDelegationRequest $delegationRequest, RejectMedicalEditDelegationRequest $rejectMedicalEditDelegationRequest): RedirectResponse
    {
        $rejected = $rejectMedicalEditDelegationRequest->handle($delegationRequest, $request->user(), $request->string('review_note')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('delegations.request_rejected', ['name' => $rejected->assistantUser->name])]);

        return back();
    }
}
