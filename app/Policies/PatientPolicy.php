<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('patient') && $user->can('appointments.book-own');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Patient $patient): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return $user->ownsPatient($patient) ? Response::allow() : Response::denyAsNotFound();
    }
}
