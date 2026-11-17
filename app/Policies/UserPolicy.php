<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Reset password manual [D-24, D-204, D-220 (1)]: pemegang `users.manage` (Superadmin atau izin langsung) terhadap akun
     * lain; akun sendiri ditolak; Superadmin sebagai sasaran hanya oleh Superadmin lain (lihat `canManage`).
     */
    public function resetPassword(User $user, User $target): bool
    {
        return $this->canManage($user, $target);
    }

    /** Ubah role dan izin langsung: hanya Superadmin, dengan batas sasaran yang sama [D-213, D-220 (1)]. */
    public function updateAccess(User $user, User $target): bool
    {
        return $user->hasRole('superadmin') && $this->canManage($user, $target);
    }

    /** Nonaktifkan/aktifkan akun: aturan sama dengan reset password, termasuk pemegang `users.manage` non-Superadmin [D-220 (1)]. */
    public function updateStatus(User $user, User $target): bool
    {
        return $this->canManage($user, $target);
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
