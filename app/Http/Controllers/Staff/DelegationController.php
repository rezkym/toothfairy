<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\GrantMedicalEditDelegation;
use App\Actions\Assistants\RevokeMedicalEditDelegation;
use App\Enums\AssignmentStatus;
use App\Enums\DelegationRequestStatus;
use App\Enums\MedicalRecordField;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\GrantMedicalEditDelegationRequest;
use App\Http\Requests\Staff\RevokeMedicalEditDelegationRequest;
use App\Http\Resources\AssistantDelegationResource;
use App\Http\Resources\DelegationAssistantOptionResource;
use App\Http\Resources\DelegationDoctorOptionResource;
use App\Http\Resources\DelegationRequestPrefillResource;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\StaffDelegationRequestResource;
use App\Http\Resources\StaffDelegationResource;
use App\Models\DoctorAssistantAssignment;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use Illuminate\Database\Eloquent\Builder;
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
        $fields = collect(MedicalRecordField::cases())->reject(fn (MedicalRecordField $field): bool => $field === MedicalRecordField::InternalNote)->values();

        return Inertia::render('staff/delegations/index', [
            'delegations' => [], 'assistants' => [], 'requests' => [],
            'myDelegations' => [], 'myRequests' => [], 'doctorOptions' => [], 'prefill' => null,
            'fields' => EnumOptionResource::collection($fields)->resolve($request),
            ...($request->user()->can('create', MedicalEditDelegation::class) ? $this->doctorProps($request) : $this->assistantProps($request)),
        ]);
    }

    /** @return array<string, mixed> */
    private function doctorProps(Request $request): array
    {
        $doctor = $request->user()->doctor()->firstOrFail();
        $delegations = MedicalEditDelegation::query()->where('doctor_id', $doctor->id)
            ->with(['assistantUser', 'branch'])->orderByDesc('id')->get();
        $activeBranchIds = $doctor->branches()->wherePivot('is_active', true)->where('branches.is_active', true)->pluck('branches.id');
        $assistants = DoctorAssistantAssignment::query()->where('doctor_id', $doctor->id)->where('status', AssignmentStatus::Active)
            ->whereIn('branch_id', $activeBranchIds)->with(['assistantUser', 'branch'])->get()
            ->sortBy([['assistantUser.name', 'asc'], ['branch_id', 'asc']])->values();
        $requests = MedicalEditDelegationRequest::query()->where('doctor_id', $doctor->id)->where('status', DelegationRequestStatus::Pending)
            ->with(['doctor', 'assistantUser', 'branch'])->orderByDesc('id')->get();

        return [
            'delegations' => StaffDelegationResource::collection($delegations)->resolve($request),
            'assistants' => DelegationAssistantOptionResource::collection($assistants)->resolve($request),
            'requests' => StaffDelegationRequestResource::collection($requests)->resolve($request),
        ];
    }

    /** @return array<string, mixed> */
    private function assistantProps(Request $request): array
    {
        $assistantId = $request->user()->id;
        $delegations = MedicalEditDelegation::query()->where('assistant_user_id', $assistantId)
            ->with(['doctor', 'assistantUser', 'branch'])->orderByDesc('id')->get();
        $requests = MedicalEditDelegationRequest::query()->where('assistant_user_id', $assistantId)
            ->with(['doctor', 'assistantUser', 'branch'])->orderByDesc('id')->get();
        $assignments = DoctorAssistantAssignment::query()->where('assistant_user_id', $assistantId)->where('status', AssignmentStatus::Active)
            ->whereHas('doctor.branches', fn (Builder $query) => $query->whereColumn('branches.id', 'doctor_assistant_assignments.branch_id')
                ->where('doctor_branches.is_active', true)->where('branches.is_active', true))
            ->with(['doctor', 'branch'])->get()->sortBy([['doctor.display_name', 'asc'], ['branch_id', 'asc']])->values();
        $doctorOptions = DelegationDoctorOptionResource::collection($assignments)->resolve($request);

        return [
            'myDelegations' => AssistantDelegationResource::collection($delegations)->resolve($request),
            'myRequests' => StaffDelegationRequestResource::collection($requests)->resolve($request),
            'doctorOptions' => $doctorOptions,
            'prefill' => DelegationRequestPrefillResource::make($doctorOptions)->resolve($request)['prefill'],
        ];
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
