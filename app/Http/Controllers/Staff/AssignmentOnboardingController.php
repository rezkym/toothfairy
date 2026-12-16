<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\CompleteAssignmentOnboarding;
use App\Enums\AssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CompleteAssignmentOnboardingRequest;
use App\Http\Resources\AssignmentOnboardingResource;
use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use App\Support\AssistantClashWarning;
use App\Support\BranchSessionQuotas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssignmentOnboardingController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        abort_unless($request->user()->hasRole('assistant'), 403);
        $assignments = DoctorAssistantAssignment::query()->where('assistant_user_id', $request->user()->id);
        $pending = (clone $assignments)->where('status', AssignmentStatus::PendingConfiguration)->orderBy('id')->first();
        if ($pending !== null) {
            return to_route('staff.onboarding.show', $pending);
        }
        if ((clone $assignments)->where('status', AssignmentStatus::Active)->exists()) {
            return to_route('dashboard');
        }

        return $this->renderOnboarding($request, null);
    }

    public function show(Request $request, DoctorAssistantAssignment $assignment): Response
    {
        Gate::authorize('viewOnboarding', $assignment);
        abort_unless($assignment->status === AssignmentStatus::PendingConfiguration, 404);

        return $this->renderOnboarding($request, $assignment);
    }

    public function complete(CompleteAssignmentOnboardingRequest $request, DoctorAssistantAssignment $assignment, CompleteAssignmentOnboarding $completeAssignmentOnboarding, AssistantClashWarning $assistantClashWarning): RedirectResponse
    {
        $completed = $completeAssignmentOnboarding->handle($assignment, $request->validated(), $request->user());
        Inertia::flash('toast', AssistantClashWarning::toast(trans('assistants.onboarding_completed'), $assistantClashWarning->forOnboarding($completed, $request->user())));
        $hasPending = DoctorAssistantAssignment::query()->where('assistant_user_id', $request->user()->id)
            ->where('status', AssignmentStatus::PendingConfiguration)->exists();

        return to_route($hasPending ? 'staff.onboarding.index' : 'dashboard');
    }

    private function renderOnboarding(Request $request, ?DoctorAssistantAssignment $assignment): Response
    {
        $assignment?->load(['doctor', 'branch']);
        $schedules = $assignment === null ? collect() : PracticeSchedule::query()->where('doctor_id', $assignment->doctor_id)
            ->where('branch_id', $assignment->branch_id)->orderBy('id')->get();

        return Inertia::render('staff/onboarding/show', [
            'onboarding' => (new AssignmentOnboardingResource($assignment, $schedules))->resolve($request),
            'branchQuotas' => BranchSessionQuotas::forBranches($assignment === null ? [] : [$assignment->branch_id]),
        ]);
    }
}
