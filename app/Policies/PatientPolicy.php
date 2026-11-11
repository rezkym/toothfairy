<?php

namespace App\Policies;

use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PatientPolicy
{
    public function viewWalkIn(User $user): bool
    {
        return $user->can('appointments.manage') && $user->can('patients.manage');
    }

    public function searchWalkIn(User $user): bool
    {
        return $this->viewWalkIn($user) && DoctorBranch::query()->operableBy($user, 'appointments.manage')->exists();
    }

    public function createForStaff(User $user, AppointmentSession $session): Response
    {
        if (! $user->can('patients.manage')) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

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
