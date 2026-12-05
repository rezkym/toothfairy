<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.manage');
    }

    /** Membuat akun: Superadmin atau pemegang izin non-Admin; Admin cabang tidak [D-242 3c, D-244 butir 2]. */
    public function create(User $user): bool
    {
        return $this->viewAny($user) && ! $user->isBranchScopedAdmin();
    }

    /**
     * Reset password manual [D-24, D-204, D-220 (1)]: pemegang `users.manage` (Superadmin atau izin langsung) terhadap akun
     * lain; akun sendiri ditolak; Superadmin sebagai sasaran hanya oleh Superadmin lain (lihat `canManage`).
     */
    public function resetPassword(User $user, User $target): Response|bool
    {
        return $this->manageTarget($user, $target);
    }

    /** Ubah role dan izin langsung: hanya Superadmin, dengan batas sasaran yang sama [D-213, D-220 (1)]. */
    public function updateAccess(User $user, User $target): bool
    {
        return $user->hasRole('superadmin') && $this->canManage($user, $target);
    }

    /** Nonaktifkan/aktifkan akun: aturan sama dengan reset password, termasuk pemegang `users.manage` non-Superadmin [D-220 (1)]. */
    public function updateStatus(User $user, User $target): Response|bool
    {
        return $this->manageTarget($user, $target);
    }

    /**
     * Ganti nomor HP akun NONAKTIF [D-237 butir 2, D-248]: hanya Superadmin (role + `users.manage`), dengan batas sasaran yang sama
     * (bukan akun sendiri, Superadmin utama tak tersentuh); target harus nonaktif.
     */
    public function changePhone(User $user, User $target): bool
    {
        return $user->hasRole('superadmin') && $this->canManage($user, $target) && $target->account_status === AccountStatus::Inactive;
    }

    /**
     * Admin cabang [D-242 3c, D-244 butir 2]: hanya akun dokter/asisten di cabangnya; akun lain tidak terlihat (404). Pelaku lain
     * memakai aturan sasaran bersama `canManage`.
     */
    private function manageTarget(User $user, User $target): Response|bool
    {
        if (! $user->isBranchScopedAdmin()) {
            return $this->canManage($user, $target);
        }

        return $this->viewAny($user) && $this->inBranchScope($user, $target) ? true : Response::denyAsNotFound();
    }

    /**
     * Definisi tunggal "akun di cabangnya" (dipakai juga `ListUsers`): bukan akun sendiri, tidak ber-role admin/superadmin, dan
     * (dokter dengan pasangan AKTIF di cabang Admin) ATAU (asisten dengan assignment Active di cabang Admin). Memakai relasi yang
     * sudah dimuat (daftar) atau memuatnya sekali (route tunggal).
     */
    private function inBranchScope(User $admin, User $target): bool
    {
        if ($target->is($admin) || $target->hasAnyRole(['admin', 'superadmin'])) {
            return false;
        }

        $branchIds = $admin->loadMissing('adminBranches')->adminBranches->pluck('id')->all();
        $target->loadMissing(['doctor.activeBranches', 'assistantAssignments']);

        return ($target->doctor?->activeBranches->pluck('id')->intersect($branchIds)->isNotEmpty() ?? false)
            || $target->assistantAssignments->contains(fn ($assignment): bool => $assignment->status === AssignmentStatus::Active && in_array($assignment->branch_id, $branchIds, true));
    }

    /**
     * Aturan sasaran bersama D-220 (1): `users.manage`, bukan akun sendiri, dan Superadmin hanya oleh Superadmin lain
     * terhadap Superadmin yang bukan utama (akun utama tidak disentuh siapa pun; dua akun utama saling terkunci).
     */
    private function canManage(User $user, User $target): bool
    {
        if (! $this->viewAny($user) || $user->is($target)) {
            return false;
        }

        return ! $target->hasRole('superadmin') || ($user->hasRole('superadmin') && ! $target->is_primary_superadmin);
    }
}
