<?php

namespace App\Policies;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AppointmentSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('schedules.manage');
    }

    public function create(User $user, Doctor $doctor, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $doctor->is_active) && $user->canOperatePractice($doctor, $branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, AppointmentSession $session): Response
    {
        return $this->create($user, $session->doctor, $session->branch);
    }
}
