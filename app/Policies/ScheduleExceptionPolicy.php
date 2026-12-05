<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\ScheduleException;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ScheduleExceptionPolicy
{
    public function __construct(private readonly PracticeSchedulePolicy $practiceSchedulePolicy) {}

    public function viewAny(User $user): bool
    {
        return $this->practiceSchedulePolicy->viewAny($user);
    }

    public function create(User $user, Doctor $doctor, Branch $branch): Response
    {
        return $this->practiceSchedulePolicy->create($user, $doctor, $branch);
    }

    public function update(User $user, ScheduleException $scheduleException): Response
    {
        return $this->create($user, $scheduleException->doctor, $scheduleException->branch);
    }
}
