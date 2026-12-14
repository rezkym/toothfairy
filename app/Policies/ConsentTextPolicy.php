<?php

namespace App\Policies;

use App\Models\ConsentText;
use App\Models\User;

class ConsentTextPolicy
{
    /** Role Superadmin dan izin `consent-texts.manage` [D-439, D-577, D-578]. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('consent-texts.manage');
    }

    public function view(User $user, ConsentText $consentText): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function publish(User $user, ConsentText $consentText): bool
    {
        return $this->viewAny($user);
    }
}
