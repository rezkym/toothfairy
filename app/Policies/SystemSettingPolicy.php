<?php

namespace App\Policies;

use App\Models\User;

class SystemSettingPolicy
{
    /** Role Superadmin dan izin `settings.manage` [D-439, D-577, D-578]. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('settings.manage');
    }

    public function update(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Masa simpan catatan audit [D-603]: hanya Superadmin pemegang `settings.manage`. */
    public function updateAuditRetention(User $user): bool
    {
        return $this->viewAny($user);
    }
}
