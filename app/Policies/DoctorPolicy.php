<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorPolicy
{
    /**
     * Penahanan SEMENTARA [D-244 butir 2, MT-T10.4-01]: `branches.manage` kini dimiliki role Admin, tetapi halaman Dokter per cabang
     * baru dikerjakan MT-T10.4-02, jadi Admin ditolak di semua aksi Dokter sampai aturan per cabang menggantikan penahanan ini.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('branches.manage') && ! $user->isBranchScopedAdmin();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function updateBranches(User $user, Doctor $doctor): bool
    {
        return $this->viewAny($user);
    }

    public function updateStatus(User $user, Doctor $doctor): bool
    {
        return $this->viewAny($user);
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
