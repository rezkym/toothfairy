<?php

namespace App\Policies;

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

    /** Reset password manual semua akun oleh Superadmin (`users.manage`); akun sendiri ditolak [D-24, D-204]. */
    public function resetPassword(User $user, User $target): bool
    {
        return $this->viewAny($user) && $user->isNot($target);
    }
}
