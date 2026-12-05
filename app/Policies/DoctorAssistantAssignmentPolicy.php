<?php

namespace App\Policies;

use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorAssistantAssignmentPolicy
{
    public function viewOnboarding(User $user, DoctorAssistantAssignment $assignment): Response
    {
        if (! $user->hasRole('assistant') || ! $user->can('schedules.manage')) {
            return Response::deny();
        }

        $hasActivePractice = DoctorBranch::query()->where('doctor_id', $assignment->doctor_id)
            ->where('branch_id', $assignment->branch_id)->where('is_active', true)
            ->whereHas('doctor', fn ($query) => $query->where('is_active', true))
            ->whereHas('branch', fn ($query) => $query->where('is_active', true))->exists();

        return $assignment->assistant_user_id === $user->id && $hasActivePractice
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function revoke(User $user, DoctorAssistantAssignment $assignment): Response
    {
        if (! $user->hasRole('doctor') || ! $user->can('assistants.manage') || ! $user->doctor()->exists()) {
            return Response::deny();
        }

        return $user->doctor()->whereKey($assignment->doctor_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
