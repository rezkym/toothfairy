<?php

namespace App\Policies;

use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MedicalEditDelegationRequestPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('assistant') && $user->can('medical-records.request-change');
    }

    public function approve(User $user, MedicalEditDelegationRequest $request): Response
    {
        if (! $user->hasRole('doctor') || ! $user->can('assistants.manage') || ! $user->doctor()->exists()) {
            return Response::deny();
        }

        return $user->doctor()->whereKey($request->doctor_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function reject(User $user, MedicalEditDelegationRequest $request): Response
    {
        return $this->approve($user, $request);
    }
}
