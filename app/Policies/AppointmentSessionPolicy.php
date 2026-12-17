<?php

namespace App\Policies;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AppointmentSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('schedules.manage');
    }

    public function create(User $user, Doctor $doctor, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $doctor->is_active) && $user->canOperatePractice($doctor, $branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, AppointmentSession $session): Response
    {
        return $this->create($user, $session->doctor, $session->branch);
    }

    /** D-148: "Panggil berikutnya" memakai aturan operateQueue D-147 pada sesi: queue.manage (403) + scope praktik (404). */
    public function callNext(User $user, AppointmentSession $session): Response
    {
        return $this->operateQueue($user, $session);
    }

    public function reorder(User $user, AppointmentSession $session): Response
    {
        return $this->operateQueue($user, $session);
    }

    /** Jadwal mundur: hak sama dengan menjalankan antrean praktik itu (domains/03-schedule-sessions/backend.md §4). */
    public function manageDelay(User $user, AppointmentSession $session): Response
    {
        return $this->operateQueue($user, $session);
    }

    private function operateQueue(User $user, AppointmentSession $session): Response
    {
        if (! $user->can('queue.manage')) {
            return Response::deny();
        }

        return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
            ? Response::allow() : Response::denyAsNotFound();
    }
}
