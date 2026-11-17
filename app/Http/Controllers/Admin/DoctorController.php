<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateDoctor;
use App\Actions\Admin\UpdateDoctorBranches;
use App\Actions\Admin\UpdateDoctorBranchStatus;
use App\Actions\Admin\UpdateDoctorStatus;
use App\Enums\AssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDoctorRequest;
use App\Http\Requests\Admin\UpdateDoctorBranchesRequest;
use App\Http\Requests\Admin\UpdateDoctorBranchStatusRequest;
use App\Http\Requests\Admin\UpdateDoctorStatusRequest;
use App\Http\Resources\BranchAdminDoctorResource;
use App\Http\Resources\BranchOptionResource;
use App\Http\Resources\DoctorResource;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Doctor::class);
        $user = $request->user();

        if ($user->isBranchScopedAdmin()) {
            return $this->branchAdminIndex($request, $user);
        }

        $doctors = Doctor::query()->with([
            'user',
            'branches' => fn ($query) => $query->where('branches.is_active', true)
                ->wherePivot('is_active', true)->orderBy('branches.id'),
        ])->addSelect(['assistants_count' => DoctorAssistantAssignment::query()
            ->selectRaw('COUNT(DISTINCT assistant_user_id)')
            ->whereColumn('doctor_id', 'doctors.id')->where('status', AssignmentStatus::Active),
        ])->orderBy('id')->get();

        return Inertia::render('admin/doctors', [
            'doctors' => DoctorResource::collection($doctors)->resolve($request),
            'branches' => BranchOptionResource::collection(Branch::query()->where('is_active', true)->orderBy('id')->get())->resolve($request),
            'can_manage_all' => true,
        ]);
    }

    /** Daftar Admin cabang [D-244 P6]: tiga query tetap (pasangan, jumlah asisten, dokter), tanpa data cabang lain. */
    private function branchAdminIndex(Request $request, User $user): Response
    {
        $branchIds = $user->adminBranches()->pluck('branches.id');
        $pairs = DoctorBranch::query()->whereIn('branch_id', $branchIds)->with(['doctor.user', 'branch'])
            ->orderBy('doctor_id')->orderBy('branch_id')->get()->groupBy('doctor_id');
        $assistantCounts = DoctorAssistantAssignment::query()->whereIn('branch_id', $branchIds)->where('status', AssignmentStatus::Active)
            ->selectRaw('doctor_id, COUNT(DISTINCT assistant_user_id) AS total')->groupBy('doctor_id')->pluck('total', 'doctor_id');

        return Inertia::render('admin/doctors', [
            'doctors' => $pairs->map(fn (Collection $doctorPairs) => (new BranchAdminDoctorResource(
                $doctorPairs->firstOrFail()->doctor, $doctorPairs, (int) ($assistantCounts[$doctorPairs->firstOrFail()->doctor_id] ?? 0),
            ))->resolve($request))->values()->all(),
            'branches' => [],
            'can_manage_all' => false,
        ]);
    }

    public function store(StoreDoctorRequest $request, CreateDoctor $createDoctor): RedirectResponse
    {
        $doctor = $createDoctor->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('doctors.created', ['name' => $doctor->display_name])]);

        return to_route('admin.doctors.index');
    }

    public function updateBranches(UpdateDoctorBranchesRequest $request, Doctor $doctor, UpdateDoctorBranches $updateDoctorBranches): RedirectResponse
    {
        $doctor = $updateDoctorBranches->handle($doctor, $request->validated('branch_ids'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('doctors.branches_updated', ['name' => $doctor->display_name])]);

        return to_route('admin.doctors.index');
    }

    public function updateBranchStatus(UpdateDoctorBranchStatusRequest $request, Doctor $doctor, Branch $branch, UpdateDoctorBranchStatus $updateDoctorBranchStatus): RedirectResponse
    {
        $isActive = $request->boolean('is_active');
        $updateDoctorBranchStatus->handle($doctor, $branch, $isActive, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans($isActive ? 'doctors.practice_activated' : 'doctors.practice_deactivated', [
            'name' => $doctor->display_name, 'branch' => $branch->name,
        ])]);

        return to_route('admin.doctors.index');
    }

    public function updateStatus(UpdateDoctorStatusRequest $request, Doctor $doctor, UpdateDoctorStatus $updateDoctorStatus): RedirectResponse
    {
        $isActive = $request->boolean('is_active');
        $doctor = $updateDoctorStatus->handle($doctor, $isActive, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans($isActive ? 'doctors.status_activated' : 'doctors.status_deactivated', ['name' => $doctor->display_name])]);

        return to_route('admin.doctors.index');
    }
}
