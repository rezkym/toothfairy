<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DoctorAssistantInvitePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('doctor') && $user->can('assistants.manage') && $user->doctor()->exists();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && $user->doctor()->where('is_active', true)->exists();
    }

    public function accept(User $user): bool
    {
        return $user->hasRole('assistant');
    }

    /**
     * Daftar undangan tertunda satu dokter [D-241 butir 1, D-242 butir 5]: Superadmin semua; Admin hanya bila dokter itu
     * berpraktik di salah satu cabangnya (selain itu 404, tanpa membocorkan keberadaan); Admin tanpa cabang ditolak Gate::before.
     */
    public function viewAnyForDoctor(User $user, Doctor $doctor): Response
    {
        if ($user->hasRole('superadmin')) {
            return Response::allow();
        }
        if (! $user->hasRole('admin')) {
            return Response::deny();
        }

        return $doctor->branches()->whereIn('branches.id', $user->adminBranches()->select('branches.id'))->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    /** Dokter pemilik, Admin pemegang cabang undangan, atau Superadmin [D-241 butir 1]; pemegang izin lain ditolak. */
    public function revoke(User $user, DoctorAssistantInvite $invite): Response
    {
        if ($user->hasRole('superadmin')) {
            return Response::allow();
        }
        if ($user->hasRole('admin') && ! $user->hasRole('doctor')) {
            return $user->administersBranch($invite->branch_id) ? Response::allow() : Response::denyAsNotFound();
        }
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return $user->doctor()->whereKey($invite->doctor_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
