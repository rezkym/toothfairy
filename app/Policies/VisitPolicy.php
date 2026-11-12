<?php

namespace App\Policies;

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;

class VisitPolicy
{
    public function updateMedicalRecord(User $user, Visit $visit): Response
    {
        if ($user->hasRole('superadmin')) {
            return Response::deny();
        }

        if ($user->hasRole('doctor')) {
            return $this->doctorMayEdit($user, $visit);
        }

        return $this->assistantMayEditByDelegation($user, $visit) ? Response::allow() : Response::deny();
    }

    private function doctorMayEdit(User $user, Visit $visit): Response
    {
        if (! $user->can('medical-records.edit')) {
            return Response::deny();
        }

        // D-165: kepemilikan kunjungan tetap berlaku setelah selesai atau praktik nonaktif.
        return $visit->doctor()->where('user_id', $user->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * D-169, 03 §4 butir 4 dan §5.4: asisten dalam scope (sama dengan membaca halaman, D-167) dan punya minimal satu
     * delegasi berlaku yang memuat field teks. Field mana yang boleh diubah diperiksa Action setelah kunci.
     */
    private function assistantMayEditByDelegation(User $user, Visit $visit): bool
    {
        if (! $user->hasRole('assistant') || ! $user->can('medical-records.view') || ! $user->canOperatePractice($visit->doctor, $visit->branch)) {
            return false;
        }

        return MedicalEditDelegation::query()->effectiveFor($user->id, $visit->doctor_id, $visit->branch_id)->get()
            ->contains(fn (MedicalEditDelegation $delegation): bool => array_intersect($delegation->allowed_fields, SaveMedicalRecord::DELEGABLE_FIELDS) !== []);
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
