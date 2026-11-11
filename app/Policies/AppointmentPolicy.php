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

    public function rescheduleForStaff(User $user, Appointment $appointment): Response
    {
        return $this->approve($user, $appointment);
    }

    public function createForStaff(User $user, AppointmentSession $session): Response
    {
        if (! $user->can('appointments.manage')) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAny(User $user): bool
    {
        return $user->can('appointments.manage');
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
}
