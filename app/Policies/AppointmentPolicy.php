<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AppointmentPolicy
{
    public function create(User $user, ?Patient $patient = null): Response
    {
        if (! $user->hasRole('patient') || ! $user->can('appointments.book-own')) {
            return Response::deny();
        }

        return $patient === null || $user->ownsPatient($patient) ? Response::allow() : Response::denyAsNotFound();
    }
}
