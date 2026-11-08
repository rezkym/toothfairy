<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\RevokeAssignment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\RevokeAssignmentRequest;
use App\Models\DoctorAssistantAssignment;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AssistantAssignmentController extends Controller
{
    public function destroy(RevokeAssignmentRequest $request, DoctorAssistantAssignment $assignment, RevokeAssignment $revokeAssignment): RedirectResponse
    {
        $revokeAssignment->handle($assignment, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('assistants.assignment_revoked')]);

        return to_route('staff.assistants.index');
    }
}
