<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorPolicy
{
    /** Daftar dokter: Superadmin atau Admin cabang, dengan izin `branches.manage` [D-439]. */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['superadmin', 'admin']) && $user->can('branches.manage');
    }

    /**
     * Tambah dokter: Superadmin atau Admin cabang berlingkup, dengan izin `branches.manage` [D-439, D-578, D-628]. Cabang praktik dokter baru
     * dibatasi ke cabang yang dipegang Admin oleh `StoreDoctorRequest`.
     */
    public function create(User $user): bool
    {
        return ($user->hasRole('superadmin') || $user->isBranchScopedAdmin()) && $user->can('branches.manage');
    }

    /**
     * Hubungkan/lepas dokter dengan cabang (set penuh) [D-628 butir 2]: Superadmin semua dokter; Admin hanya dokter yang terlihat di
     * daftarnya (ada pasangan, aktif maupun nonaktif, di cabang yang ia pegang), lainnya 404; hubungan dengan cabang lain tak disentuh.
     */
    public function updateBranches(User $user, Doctor $doctor): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        if ($user->hasRole('superadmin')) {
            return Response::allow();
        }

        return DoctorBranch::query()->where('doctor_id', $doctor->id)->whereIn('branch_id', $user->adminBranches()->select('branches.id'))->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    /** Status global dokter: khusus role Superadmin dan izinnya [D-242 butir 3b, D-439, D-578, D-628]. */
    public function updateStatus(User $user, Doctor $doctor): bool
    {
        return $user->hasRole('superadmin') && $user->can('branches.manage');
    }

    /**
     * Aktif/nonaktif praktik di satu cabang [D-242 butir 3b, D-439]: pasangan harus ada; Superadmin semua cabang, Admin hanya di cabangnya (lainnya 404).
     */
    public function updatePractice(User $user, Doctor $doctor, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        if (! DoctorBranch::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->exists()) {
            return Response::denyAsNotFound();
        }

        return $user->hasRole('superadmin') || $user->administersBranch($branch) ? Response::allow() : Response::denyAsNotFound();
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
