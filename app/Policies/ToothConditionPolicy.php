<?php

namespace App\Policies;

use App\Models\ToothCondition;
use App\Models\User;

class ToothConditionPolicy
{
    /** Role Superadmin dan izin `settings.manage` [D-439, D-577, D-578]. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('settings.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, ToothCondition $toothCondition): bool
    {
        return $this->viewAny($user);
    }
}
