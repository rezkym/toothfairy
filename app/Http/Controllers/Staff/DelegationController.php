<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\GrantMedicalEditDelegation;
use App\Actions\Assistants\RevokeMedicalEditDelegation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\GrantMedicalEditDelegationRequest;
use App\Http\Requests\Staff\RevokeMedicalEditDelegationRequest;
use App\Models\MedicalEditDelegation;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DelegationController extends Controller
{
    public function store(GrantMedicalEditDelegationRequest $request, GrantMedicalEditDelegation $grantMedicalEditDelegation): RedirectResponse
    {
        $delegation = $grantMedicalEditDelegation->handle([
            'assistant_user_id' => $request->integer('assistant_user_id'), 'branch_id' => $request->integer('branch_id'),
            'allowed_fields' => $request->array('allowed_fields'), 'can_manage_visibility' => $request->boolean('can_manage_visibility'),
            'valid_until' => $request->string('valid_until')->toString(),
        ], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('delegations.granted', ['name' => $delegation->assistantUser->name])]);

        return back();
    }

    public function destroy(RevokeMedicalEditDelegationRequest $request, MedicalEditDelegation $delegation, RevokeMedicalEditDelegation $revokeMedicalEditDelegation): RedirectResponse
    {
        $revoked = $revokeMedicalEditDelegation->handle($delegation, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('delegations.revoked', ['name' => $revoked->assistantUser->name])]);

        return back();
    }
}
