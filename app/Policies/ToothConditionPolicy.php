<?php

namespace App\Policies;

use App\Models\ToothCondition;
use App\Models\User;

class ToothConditionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('settings.manage');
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
