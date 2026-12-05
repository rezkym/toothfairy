<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\RevokeAssignment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AssistantInviteIndexRequest;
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

        // Daftar tetap pada segmen/halaman/cari/urutan yang sama [D-330].
        return to_route('staff.assistants.index', AssistantInviteIndexRequest::listQuery($request->query()));
    }
}
