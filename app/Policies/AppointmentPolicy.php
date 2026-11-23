<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): Response
    {
        return $this->create($user, $appointment->patient);
    }

    public function viewForStaff(User $user, Appointment $appointment): Response
    {
        return $this->approve($user, $appointment);
    }

    public function cancel(User $user, Appointment $appointment): Response
    {
        return $this->create($user, $appointment->patient);
    }

    public function cancelForStaff(User $user, Appointment $appointment): Response
    {
        return $this->approve($user, $appointment);
    }

    public function reschedule(User $user, Appointment $appointment): Response
    {
        return $this->create($user, $appointment->patient);
    }

    /** Mengubah jadwal janji pasien bukan tugas dokter [D-266]; persetujuan dan pembatalan tidak berubah. */
    public function rescheduleForStaff(User $user, Appointment $appointment): Response
    {
        return $user->isClinicalOnlyDoctor() ? Response::deny() : $this->approve($user, $appointment);
    }

    public function createForStaff(User $user, AppointmentSession $session): Response
    {
        if (! $user->can('appointments.manage')) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function checkIn(User $user, Appointment $appointment): Response
    {
        return $this->operateQueue($user, $appointment);
    }

    public function startService(User $user, Appointment $appointment): Response
    {
        return $this->operateQueue($user, $appointment);
    }

    public function complete(User $user, Appointment $appointment): Response
    {
        return $this->operateQueue($user, $appointment);
    }

    public function markNoShow(User $user, Appointment $appointment): Response
    {
        return $this->operateQueue($user, $appointment);
    }

    public function restore(User $user, Appointment $appointment): Response
    {
        return $this->operateQueue($user, $appointment);
    }

    public function viewAny(User $user): bool
    {
        return $user->can('appointments.manage');
    }

    /** D-148: halaman antrean petugas mewajibkan queue.manage (appointments.manage tidak menggantikan). */
    public function viewQueue(User $user): bool
    {
        return $user->can('queue.manage');
    }

    public function approve(User $user, Appointment $appointment): Response
    {
        if (! $user->can('appointments.manage')) {
            return Response::deny();
        }

        $session = $appointment->session;

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function reject(User $user, Appointment $appointment): Response
    {
        return $this->approve($user, $appointment);
    }

    public function create(User $user, ?Patient $patient = null): Response
    {
        if (! $user->hasRole('patient') || ! $user->can('appointments.book-own')) {
            return Response::deny();
        }

        return $patient === null || $user->ownsPatient($patient) ? Response::allow() : Response::denyAsNotFound();
    }

    /** D-147: antrean memakai queue.manage dengan scope praktik yang sama seperti approve() (D-120). */
    private function operateQueue(User $user, Appointment $appointment): Response
    {
        if (! $user->can('queue.manage')) {
            return Response::deny();
        }

        $session = $appointment->session;

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }
}
