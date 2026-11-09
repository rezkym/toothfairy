<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PracticeSchedulePolicy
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

    public function update(User $user, PracticeSchedule $practiceSchedule): Response
    {
        return $this->create($user, $practiceSchedule->doctor, $practiceSchedule->branch);
    }
}
