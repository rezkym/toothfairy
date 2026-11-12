<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;

class VisitPolicy
{
    public function updateMedicalRecord(User $user, Visit $visit): Response
    {
        if ($user->hasRole('superadmin') || ! $user->hasRole('doctor') || ! $user->can('medical-records.edit')) {
            return Response::deny();
        }

        // D-165: kepemilikan kunjungan tetap berlaku setelah selesai atau praktik nonaktif.
        return $visit->doctor()->where('user_id', $user->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
