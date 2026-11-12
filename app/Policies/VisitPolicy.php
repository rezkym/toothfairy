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

    /** D-167: membaca halaman kunjungan petugas; 03 §4 butir 4 (dokter pemilik, asisten dalam scope, superadmin tidak). */
    public function view(User $user, Visit $visit): Response
    {
        $isDoctor = $user->hasRole('doctor');
        if ($user->hasRole('superadmin') || ! ($isDoctor || $user->hasRole('assistant')) || ! $user->can('medical-records.view')) {
            return Response::deny();
        }

        // Dokter lain 404: pembacaan lintas dokter + log activitylog = MT-T6.9-01.
        $allowed = $isDoctor
            ? $visit->doctor()->where('user_id', $user->id)->exists()
            : $user->canOperatePractice($visit->doctor, $visit->branch);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
