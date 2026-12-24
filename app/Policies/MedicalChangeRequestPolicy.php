<?php

namespace App\Policies;

use App\Models\MedicalChangeRequest;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;

class MedicalChangeRequestPolicy
{
    public function __construct(private readonly VisitPolicy $visitPolicy) {}

    public function viewAny(User $user): bool
    {
        if ($user->readsAllClinicalRecords()) {
            return true;
        }
        if ($user->hasRole('superadmin') || ! $user->can('medical-records.view')) {
            return false;
        }

        return $this->reviewAny($user)
            || ($user->hasRole('assistant') && $user->can('medical-records.request-change'));
    }

    /** Jalur audiens dokter dipakai bersama daftar dan hitungan; histori tidak dibatasi praktik aktif. */
    public function reviewAny(User $user): bool
    {
        return ! $user->hasRole('superadmin') && $user->hasRole('doctor')
            && $user->can('medical-records.view') && $user->can('medical-records.edit') && $user->doctor()->exists();
    }

    public function create(User $user, Visit $visit): Response
    {
        if ($user->hasRole('superadmin') || ! $user->hasRole('assistant')
            || ! $user->can('medical-records.request-change') || ! $user->can('medical-records.view')) {
            return Response::deny();
        }

        // D-599 butir 1: akun dokter sekaligus asisten pada kunjungan miliknya memakai aturan dokter pemilik (tidak mengajukan).
        if ($this->visitPolicy->ownsVisit($user, $visit)) {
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
