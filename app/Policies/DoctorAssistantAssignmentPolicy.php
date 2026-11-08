<?php

namespace App\Policies;

use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorAssistantAssignmentPolicy
{
    public function revoke(User $user, DoctorAssistantAssignment $assignment): Response
    {
        if (! $user->hasRole('doctor') || ! $user->can('assistants.manage') || ! $user->doctor()->exists()) {
            return Response::deny();
        }

        return $user->doctor()->whereKey($assignment->doctor_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
