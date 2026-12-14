<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateDoctor;
use App\Actions\Admin\ListDoctors;
use App\Actions\Admin\UpdateDoctorBranches;
use App\Actions\Admin\UpdateDoctorBranchStatus;
use App\Actions\Admin\UpdateDoctorStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexDoctorRequest;
use App\Http\Requests\Admin\StoreDoctorRequest;
use App\Http\Requests\Admin\UpdateDoctorBranchesRequest;
use App\Http\Requests\Admin\UpdateDoctorBranchStatusRequest;
use App\Http\Requests\Admin\UpdateDoctorStatusRequest;
use App\Http\Resources\BranchAdminDoctorResource;
use App\Http\Resources\BranchOptionResource;
use App\Http\Resources\DoctorResource;
use App\Models\Branch;
use App\Models\Doctor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends Controller
{
    public function index(IndexDoctorRequest $request, ListDoctors $listDoctors): Response
    {
        $user = $request->user();
        $scoped = $user->isBranchScopedAdmin();
        $doctors = $listDoctors->handle($request->validated('q'), $user, $request->perPage());

        return Inertia::render('admin/doctors', [
            'doctors' => $scoped ? BranchAdminDoctorResource::collection($doctors) : DoctorResource::collection($doctors),
            'filters' => ['q' => $request->validated('q')],
            // Pilihan cabang sheet tambah dokter dan cabang praktik: Admin cabang hanya cabang aktif yang ia pegang [D-628].
            'branches' => BranchOptionResource::collection($scoped ? $user->activeAdminBranches() : Branch::query()->where('is_active', true)->orderBy('id')->get())->resolve($request),
            // `can_manage_all` = status global dokter (Superadmin); `can_create` memuat Admin cabang; `can_invite` = tombol "Buat undangan" Admin [D-628].
            'can_manage_all' => ! $scoped,
            'can_create' => $user->can('create', Doctor::class),
            'can_invite' => $scoped,
            'invite_settings' => [
                'valid_days_default' => config('clinic.invite_valid_days_default'),
                'valid_days_min' => config('clinic.invite_valid_days_min'), 'valid_days_max' => config('clinic.invite_valid_days_max'),
            ],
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
