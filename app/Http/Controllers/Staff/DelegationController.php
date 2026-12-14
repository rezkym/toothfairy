<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\GrantMedicalEditDelegation;
use App\Actions\Assistants\RevokeMedicalEditDelegation;
use App\Enums\AssignmentStatus;
use App\Enums\MedicalRecordField;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\DelegationIndexRequest;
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
use App\Support\ListPagination;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DelegationController extends Controller
{
    public function index(DelegationIndexRequest $request): Response
    {
        Gate::authorize('viewAny', MedicalEditDelegation::class);
        $fields = collect(MedicalRecordField::cases())->reject(fn (MedicalRecordField $field): bool => $field === MedicalRecordField::InternalNote)->values();
        $emptyPage = fn (): LengthAwarePaginator => new LengthAwarePaginator([], 0, ListPagination::PER_PAGE);

        return Inertia::render('staff/delegations/index', [
            'delegations' => StaffDelegationResource::collection($emptyPage()), 'assistants' => [], 'requests' => StaffDelegationRequestResource::collection($emptyPage()),
            'myDelegations' => AssistantDelegationResource::collection($emptyPage()), 'myRequests' => StaffDelegationRequestResource::collection($emptyPage()),
            'doctorOptions' => [], 'prefill' => null,
            // D-597: batas atas "Berlaku sampai" untuk kedua sheet, dari satu konstanta server.
            'maxDelegationValidUntil' => MedicalEditDelegation::maxValidUntil()->toISOString(),
            'fields' => EnumOptionResource::collection($fields)->resolve($request),
            'filters' => array_combine(DelegationIndexRequest::SEARCH_KEYS, array_map($request->termFor(...), DelegationIndexRequest::SEARCH_KEYS)),
            'attention' => ['delegations' => 0, 'requests' => 0],
            ...($request->user()->can('create', MedicalEditDelegation::class) ? $this->doctorProps($request) : $this->assistantProps($request)),
        ]);
    }

    /** @return array<string, mixed> */
    private function doctorProps(DelegationIndexRequest $request): array
    {
        $doctor = $request->user()->doctor()->firstOrFail();
        $delegations = MedicalEditDelegation::query()->where('doctor_id', $doctor->id)
            ->with(['assistantUser', 'branch'])
            ->tap(fn (Builder $query) => ListSearch::apply($query, $request->termFor('delegations_q'), ['assistantUser' => 'name', 'branch' => 'name']))
            ->tap(fn (Builder $query) => $request->delegationListSort()->apply($query, $request->validated()))
            ->paginate($request->perPage('delegations_per_page'), pageName: 'delegations_page')->withQueryString();
        $activeBranchIds = $doctor->branches()->wherePivot('is_active', true)->where('branches.is_active', true)->pluck('branches.id');
        $assistants = DoctorAssistantAssignment::query()->where('doctor_id', $doctor->id)->where('status', AssignmentStatus::Active)
            ->whereIn('branch_id', $activeBranchIds)->with(['assistantUser', 'branch'])->get()
            ->sortBy([['assistantUser.name', 'asc'], ['branch_id', 'asc']])->values();
        $requests = MedicalEditDelegationRequest::query()->where('doctor_id', $doctor->id)->pending()
            ->with(['doctor', 'assistantUser', 'branch'])
            ->tap(fn (Builder $query) => ListSearch::apply($query, $request->termFor('requests_q'), ['assistantUser' => 'name', 'branch' => 'name']))
            ->tap(fn (Builder $query) => $request->requestListSort()->apply($query, $request->validated()))
            ->paginate($request->perPage('requests_per_page'), pageName: 'requests_page')->withQueryString();

        return [
            'delegations' => StaffDelegationResource::collection($delegations),
            'assistants' => DelegationAssistantOptionResource::collection($assistants)->resolve($request),
            'requests' => StaffDelegationRequestResource::collection($requests),
            // Pil perhatian tab (D-333): tidak ikut hasil cari; Permintaan = sumber yang sama dengan angka menu (D-122).
            'attention' => [
                'delegations' => MedicalEditDelegation::query()->where('doctor_id', $doctor->id)->endingWithin()->count(),
                'requests' => MedicalEditDelegationRequest::query()->where('doctor_id', $doctor->id)->pending()->count(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function assistantProps(DelegationIndexRequest $request): array
    {
        $assistantId = $request->user()->id;
        $searchDoctorOrBranch = fn (string $key) => fn (Builder $query) => ListSearch::apply($query, $request->termFor($key), ['doctor' => 'display_name', 'branch' => 'name']);
        $delegations = MedicalEditDelegation::query()->where('assistant_user_id', $assistantId)
            ->with(['doctor', 'assistantUser', 'branch'])->tap($searchDoctorOrBranch('my_delegations_q'))
            ->tap(fn (Builder $query) => $request->myDelegationListSort()->apply($query, $request->validated()))
            ->paginate($request->perPage('my_delegations_per_page'), pageName: 'my_delegations_page')->withQueryString();
        $requests = MedicalEditDelegationRequest::query()->where('assistant_user_id', $assistantId)
            ->with(['doctor', 'assistantUser', 'branch'])->tap($searchDoctorOrBranch('my_requests_q'))
            ->tap(fn (Builder $query) => $request->myRequestListSort()->apply($query, $request->validated()))
            ->paginate($request->perPage('my_requests_per_page'), pageName: 'my_requests_page')->withQueryString();
        $assignments = DoctorAssistantAssignment::query()->where('assistant_user_id', $assistantId)->where('status', AssignmentStatus::Active)
            ->whereHas('doctor', fn (Builder $query) => $query->where('is_active', true))
            ->whereHas('doctor.branches', fn (Builder $query) => $query->whereColumn('branches.id', 'doctor_assistant_assignments.branch_id')
                ->where('doctor_branches.is_active', true)->where('branches.is_active', true))
            ->with(['doctor', 'branch'])->get()->sortBy([['doctor.display_name', 'asc'], ['branch_id', 'asc']])->values();
        $doctorOptions = DelegationDoctorOptionResource::collection($assignments)->resolve($request);

        return [
            'myDelegations' => AssistantDelegationResource::collection($delegations),
            'myRequests' => StaffDelegationRequestResource::collection($requests),
            'doctorOptions' => $doctorOptions,
            'prefill' => DelegationRequestPrefillResource::make($doctorOptions)->resolve($request)['prefill'],
            'attention' => [
                'delegations' => MedicalEditDelegation::query()->where('assistant_user_id', $assistantId)->endingWithin()->count(),
                'requests' => MedicalEditDelegationRequest::query()->where('assistant_user_id', $assistantId)->pending()->count(),
            ],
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
