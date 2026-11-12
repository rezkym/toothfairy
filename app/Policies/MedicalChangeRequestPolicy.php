<?php

namespace App\Policies;

use App\Models\MedicalChangeRequest;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;

class MedicalChangeRequestPolicy
{
    public function create(User $user, Visit $visit): Response
    {
        if ($user->hasRole('superadmin') || ! $user->hasRole('assistant')
            || ! $user->can('medical-records.request-change') || ! $user->can('medical-records.view')) {
            return Response::deny();
        }

        return $user->canOperatePractice($visit->doctor, $visit->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function approve(User $user, MedicalChangeRequest $request): Response
    {
        if ($user->hasRole('superadmin') || ! $user->hasRole('doctor') || ! $user->can('medical-records.edit')) {
            return Response::deny();
        }

        // D-165/175: pemilik kunjungan boleh meninjau histori walaupun praktik atau assignment tidak aktif.
        $visit = $request->medicalRecord->visit;

        return $visit->doctor()->where('user_id', $user->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function reject(User $user, MedicalChangeRequest $request): Response
    {
        return $this->approve($user, $request);
    }
}
