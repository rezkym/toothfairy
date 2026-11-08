<?php

namespace App\Policies;

use App\Models\DoctorAssistantInvite;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorAssistantInvitePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('doctor') && $user->can('assistants.manage') && $user->doctor()->exists();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && $user->doctor()->where('is_active', true)->exists();
    }

    public function accept(User $user): bool
    {
        return $user->hasRole('assistant');
    }

    public function revoke(User $user, DoctorAssistantInvite $invite): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return $user->doctor()->whereKey($invite->doctor_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
