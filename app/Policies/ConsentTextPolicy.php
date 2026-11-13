<?php

namespace App\Policies;

use App\Models\ConsentText;
use App\Models\User;

class ConsentTextPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('consent-texts.manage');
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
