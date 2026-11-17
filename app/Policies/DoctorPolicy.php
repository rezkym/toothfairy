<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('branches.manage');
    }

    /** Tambah dokter, hubungkan cabang (set penuh), dan status global: khusus Superadmin/pemegang non-Admin [D-242 butir 3b, D-244 P4]. */
    public function create(User $user): bool
    {
        return $this->viewAny($user) && ! $user->isBranchScopedAdmin();
    }

    public function updateBranches(User $user, Doctor $doctor): bool
    {
        return $this->create($user);
    }

    public function updateStatus(User $user, Doctor $doctor): bool
    {
        return $this->create($user);
    }

    /**
     * Aktif/nonaktif praktik di satu cabang [D-242 butir 3b]: pasangan harus ada; Admin hanya di cabangnya (lainnya 404).
     */
    public function updatePractice(User $user, Doctor $doctor, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        if (! DoctorBranch::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->exists()) {
            return Response::denyAsNotFound();
        }

        return ! $user->isBranchScopedAdmin() || $user->administersBranch($branch) ? Response::allow() : Response::denyAsNotFound();
    }

    public function updateLateTolerance(User $user, Doctor $doctor): Response
    {
        if (! $user->can('schedules.manage')) {
            return Response::deny();
        }

        if ($user->hasRole('superadmin')) {
            return Response::allow();
        }

        if (! $doctor->is_active) {
            return Response::denyAsNotFound();
        }

        if ($doctor->user_id === $user->id) {
            return Response::allow();
        }

        return $doctor->branches()->get()->contains(fn (Branch $branch): bool => $user->canOperatePractice($doctor, $branch))
            ? Response::allow() : Response::denyAsNotFound();
    }
}
