<?php

namespace App\Policies;

use App\Models\User;

class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('branches.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
