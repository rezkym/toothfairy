<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SystemSettingPolicy
{
    /** Halaman Pengaturan sistem: Superadmin (semua seksi) atau Admin cabang (hanya kuota cabangnya) [D-625]. */
    public function viewAny(User $user): bool
    {
        return $this->manage($user) || $this->isBranchAdmin($user);
    }

    /** Kontak bantuan: hanya Superadmin [D-439, D-577, D-578]. */
    public function update(User $user): bool
    {
        return $this->manage($user);
    }

    /** Masa simpan catatan audit [D-603]: hanya Superadmin pemegang `settings.manage`. */
    public function updateAuditRetention(User $user): bool
    {
        return $this->manage($user);
    }

    /** Kuota satu cabang: Superadmin semua cabang; Admin cabang hanya cabangnya (cabang lain 404) [D-623, D-625]. */
    public function updateSessionQuota(User $user, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return $this->manage($user) || $user->administersBranch($branch) ? Response::allow() : Response::denyAsNotFound();
    }

    /** "Terapkan ke semua cabang": hanya Superadmin [D-623, D-625]. */
    public function updateAllSessionQuotas(User $user): bool
    {
        return $this->manage($user);
    }

    /** Role Superadmin dan izin `settings.manage` [D-439, D-577, D-578]. */
    private function manage(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('settings.manage');
    }

    /** Admin cabang: role `admin` dengan izin `branches.manage` (Admin tanpa cabang sudah ditolak `Gate::before`) [D-244, D-625]. */
    private function isBranchAdmin(User $user): bool
    {
        return $user->hasRole('admin') && $user->can('branches.manage');
    }
}
