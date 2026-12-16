<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Assistants\AcceptAssistantInvite;
use App\Actions\Assistants\CreateAssistantInvite;
use App\Actions\Assistants\RevokeAssistantInvite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AcceptAssistantInviteRequest;
use App\Http\Requests\Staff\AssistantInviteIndexRequest;
use App\Http\Requests\Staff\RevokeAssistantInviteRequest;
use App\Http\Requests\Staff\StoreAssistantInviteRequest;
use App\Http\Resources\AssistantInviteResource;
use App\Http\Resources\BranchOptionResource;
use App\Http\Resources\StaffAssistantResource;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Support\AssistantClashWarning;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssistantInviteController extends Controller
{
    public function index(AssistantInviteIndexRequest $request): Response
    {
        Gate::authorize('viewAny', DoctorAssistantInvite::class);
        $doctor = $request->user()->doctor()->firstOrFail();
        $assistants = DoctorAssistantAssignment::query()->where('doctor_id', $doctor->id)
            ->with(['assistantUser', 'branch'])
            ->tap(fn (Builder $query) => ListSearch::apply($query, $request->term(), ['assistantUser' => 'name', 'branch' => 'name']))
            ->tap(fn (Builder $query) => $request->assistantListSort()->apply($query, $request->validated()))
            ->paginate($request->perPage('assistants_per_page'), pageName: 'assistants_page')->withQueryString();
        $invites = DoctorAssistantInvite::query()->where('doctor_id', $doctor->id)->with('branch')
            ->tap(fn (Builder $query) => ListSearch::apply($query, $request->term(), ['branch' => 'name']))
            ->tap(fn (Builder $query) => $request->inviteListSort()->apply($query, $request->validated()))
            ->paginate($request->perPage('invites_per_page'), pageName: 'invites_page')->withQueryString();
        $branches = $doctor->branches()->wherePivot('is_active', true)->where('branches.is_active', true)->orderBy('branches.id')->get();

        return Inertia::render('staff/assistants/index', [
            'assistants' => StaffAssistantResource::collection($assistants),
            'invites' => AssistantInviteResource::collection($invites),
            'filters' => ['q' => $request->term()],
            'branches' => BranchOptionResource::collection($branches)->resolve($request),
            'inviteSettings' => [
                'valid_days_default' => config('clinic.invite_valid_days_default'),
                'valid_days_min' => config('clinic.invite_valid_days_min'), 'valid_days_max' => config('clinic.invite_valid_days_max'),
            ],
        ]);
    }

    public function store(StoreAssistantInviteRequest $request, CreateAssistantInvite $createAssistantInvite): JsonResponse
    {
        $code = $createAssistantInvite->handle([
            'branch_id' => $request->integer('branch_id'), 'valid_days' => $request->integer('valid_days'),
        ], $request->user());

        return response()->json([
            'code' => $code, 'toast' => ['type' => 'success', 'message' => trans('assistants.created')],
        ], 201, ['Cache-Control' => 'no-store']);
    }

    public function accept(AcceptAssistantInviteRequest $request, AcceptAssistantInvite $acceptAssistantInvite, AssistantClashWarning $assistantClashWarning): RedirectResponse
    {
        $assignment = $acceptAssistantInvite->handle($request->validated('code'), $request->user());
        Inertia::flash('toast', AssistantClashWarning::toast(trans('assistants.accepted'), $assistantClashWarning->forAcceptedInvite($assignment, $request->user())));

        return back();
    }

    public function destroy(RevokeAssistantInviteRequest $request, DoctorAssistantInvite $invite, RevokeAssistantInvite $revokeAssistantInvite): RedirectResponse
    {
        $revokeAssistantInvite->handle($invite, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('assistants.revoked')]);

        // Dokter pemilik kembali ke daftar asistennya, pada segmen/halaman/cari/urutan yang sama [D-330]; Admin/Superadmin kembali ke halaman asal [D-249].
        return $request->user()->doctor()->whereKey($invite->doctor_id)->exists()
            ? to_route('staff.assistants.index', AssistantInviteIndexRequest::listQuery($request->query()))
            : back(fallback: route('admin.doctors.index'));
    }
}
