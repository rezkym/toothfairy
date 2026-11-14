<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateDoctor;
use App\Actions\Admin\UpdateDoctorBranches;
use App\Actions\Admin\UpdateDoctorStatus;
use App\Enums\AssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDoctorRequest;
use App\Http\Requests\Admin\UpdateDoctorBranchesRequest;
use App\Http\Requests\Admin\UpdateDoctorStatusRequest;
use App\Http\Resources\BranchOptionResource;
use App\Http\Resources\DoctorResource;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Doctor::class);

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

    public function updateStatus(UpdateDoctorStatusRequest $request, Doctor $doctor, UpdateDoctorStatus $updateDoctorStatus): RedirectResponse
    {
        $isActive = $request->boolean('is_active');
        $doctor = $updateDoctorStatus->handle($doctor, $isActive, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans($isActive ? 'doctors.status_activated' : 'doctors.status_deactivated', ['name' => $doctor->display_name])]);

        return to_route('admin.doctors.index');
    }
}
