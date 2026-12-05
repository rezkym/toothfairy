<?php

namespace App\Policies;

use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class PatientPolicy
{
    /** Peran akun staf: reset passwordnya mengikuti `UserPolicy::resetPassword` [D-24, D-204, D-220 (1)]. */
    private const array STAFF_ROLES = ['doctor', 'assistant', 'admin', 'superadmin'];

    /** Pencarian akun dipakai bersama dialog Pindahkan/Tautkan akun di halaman Pasien, sehingga tidak digerbang peran [D-268]. */
    public function viewAccountSearch(User $user): bool
    {
        return $user->can('appointments.manage') && $user->can('patients.manage');
    }

    public function searchAccounts(User $user): bool
    {
        return $this->viewAccountSearch($user) && $this->hasOperablePractice($user);
    }

    /** Walk-in bukan tugas dokter; izin dokter tidak dicabut, yang ditambah gerbang peran [D-266]. */
    public function viewWalkIn(User $user): bool
    {
        return $this->viewAccountSearch($user) && ! $user->isClinicalOnlyDoctor();
    }

    public function searchWalkIn(User $user): bool
    {
        return $this->viewWalkIn($user) && $this->hasOperablePractice($user);
    }

    public function viewAnyForStaff(User $user): bool
    {
        return $user->can('patients.manage');
    }

    public function searchForStaff(User $user): bool
    {
        return $this->viewAnyForStaff($user) && DoctorBranch::query()->operableBy($user, 'patients.manage')->exists();
    }

    public function viewForStaff(User $user, Patient $patient): Response
    {
        if (! $this->viewAnyForStaff($user)) {
            return Response::deny();
        }

        return Patient::query()->whereKey($patient->id)->visibleToStaff($user)->exists() ? Response::allow() : Response::denyAsNotFound();
    }

    public function updateForStaff(User $user, Patient $patient): Response
    {
        return $this->viewForStaff($user, $patient);
    }

    /** Pindah akun: izin `patients.move-account` + aturan detail D-132 (di luar aturan 404) [D-134]. */
    public function moveAccountForStaff(User $user, Patient $patient): Response
    {
        return $user->can('patients.move-account') ? $this->viewForStaff($user, $patient) : Response::deny();
    }

    /** Tautkan akun: `patients.manage` + aturan detail D-132 [D-134]. */
    public function linkAccountForStaff(User $user, Patient $patient): Response
    {
        return $this->viewForStaff($user, $patient);
    }

    /**
     * Reset password manual akun pemilik pasien [D-24, D-204, D-220 (1)]: `patients.manage` + scope D-132 (404 lebih dulu);
     * akun sendiri ditolak; akun berperan staf (termasuk staf yang juga pasien) mengikuti `UserPolicy::resetPassword`
     * (Superadmin utama tidak dapat direset siapa pun); pemilik akun pasien murni tidak berubah.
     */
    public function resetPasswordForStaff(User $user, Patient $patient): Response
    {
        $view = $this->viewForStaff($user, $patient);
        if (! $view->allowed()) {
            return $view;
        }

        $owner = $patient->accountUser;
        if ($owner === null) {
            return Response::allow();
        }

        if ($owner->is($user)) {
            return Response::deny();
        }

        if ($owner->hasAnyRole(self::STAFF_ROLES) && ! Gate::forUser($user)->allows('resetPassword', $owner)) {
            return Response::deny();
        }

        return Response::allow();
    }

    private function hasOperablePractice(User $user): bool
    {
        return DoctorBranch::query()->operableBy($user, 'appointments.manage')->exists();
    }

    public function createForStaff(User $user, AppointmentSession $session): Response
    {
        if (! $user->can('patients.manage')) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole('patient') && $user->can('appointments.book-own');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Patient $patient): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return $user->ownsPatient($patient) ? Response::allow() : Response::denyAsNotFound();
    }
}
