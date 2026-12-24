<?php

namespace App\Policies;

use App\Models\Treatment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Hak bank tindakan (domains/06-clinical-records/spec-bank-tindakan.md §3). */
class TreatmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manageAll($user) || $this->isBranchAdmin($user);
    }

    /** Kolom Superadmin: role `superadmin` dan izin `settings.manage`. */
    public function manageAll(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('settings.manage');
    }

    /** Admin cabang menambah hanya bila memegang cabang aktif. */
    public function create(User $user): bool
    {
        return $this->manageAll($user) || ($this->isBranchAdmin($user) && $user->activeAdminBranches()->isNotEmpty());
    }

    /** Admin cabang hanya mengubah tindakan cabang yang ia pegang; milik cabang lain 404. */
    public function update(User $user, Treatment $treatment): Response
    {
        if ($this->manageAll($user)) {
            return Response::allow();
        }

        if (! $this->isBranchAdmin($user) || $treatment->branch_id === null) {
            return Response::deny();
        }

        return $user->administersBranch($treatment->branch_id) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Role `admin`, izin `branches.manage`, dan memegang cabang. Syarat cabang diperiksa di sini karena `Gate::before` tidak
     * menolak akun admin yang juga dokter atau asisten.
     */
    private function isBranchAdmin(User $user): bool
    {
        return $user->hasRole('admin') && $user->can('branches.manage') && $user->loadMissing('adminBranches')->adminBranches->isNotEmpty();
    }
}
