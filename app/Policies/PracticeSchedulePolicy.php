<?php

namespace App\Policies;

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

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

    public function configureOnboarding(User $user, PracticeSchedule $practiceSchedule, DoctorAssistantAssignment $assignment): Response
    {
        $response = Gate::forUser($user)->inspect('viewOnboarding', $assignment);
        if ($response->denied()) {
            return $response;
        }

        return DoctorAssistantAssignment::query()->whereKey($assignment->id)->where('assistant_user_id', $user->id)
            ->where('status', AssignmentStatus::PendingConfiguration)->where('doctor_id', $practiceSchedule->doctor_id)
            ->where('branch_id', $practiceSchedule->branch_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
