<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\GrantMedicalEditDelegation;
use App\Actions\Assistants\RevokeMedicalEditDelegation;
use App\Enums\AssignmentStatus;
use App\Enums\MedicalRecordField;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\GrantMedicalEditDelegationRequest;
use App\Http\Requests\Staff\RevokeMedicalEditDelegationRequest;
use App\Http\Resources\DelegationAssistantOptionResource;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\StaffDelegationResource;
use App\Models\DoctorAssistantAssignment;
use App\Models\MedicalEditDelegation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DelegationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MedicalEditDelegation::class);
        $doctor = $request->user()->doctor()->firstOrFail();
        $delegations = MedicalEditDelegation::query()->where('doctor_id', $doctor->id)
            ->with(['assistantUser', 'branch'])->orderByDesc('id')->get();
        $activeBranchIds = $doctor->branches()->wherePivot('is_active', true)->where('branches.is_active', true)->pluck('branches.id');
        $assistants = DoctorAssistantAssignment::query()->where('doctor_id', $doctor->id)->where('status', AssignmentStatus::Active)
            ->whereIn('branch_id', $activeBranchIds)->with(['assistantUser', 'branch'])->get()
            ->sortBy([['assistantUser.name', 'asc'], ['branch_id', 'asc']])->values();
        $fields = collect(MedicalRecordField::cases())->reject(fn (MedicalRecordField $field): bool => $field === MedicalRecordField::InternalNote)->values();

        return Inertia::render('staff/delegations/index', [
            'delegations' => StaffDelegationResource::collection($delegations)->resolve($request),
            'assistants' => DelegationAssistantOptionResource::collection($assistants)->resolve($request),
            'fields' => EnumOptionResource::collection($fields)->resolve($request),
        ]);
    }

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
