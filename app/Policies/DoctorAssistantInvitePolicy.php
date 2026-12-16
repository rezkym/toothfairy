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

    /**
     * Buat undangan untuk satu dokter oleh Admin cabang [D-628 butir 1]: hanya bila dokter itu berpraktik di salah satu cabang yang ia
     * pegang (selain itu 404) dan dokter aktif; Superadmin tidak punya jalur ini [spec-aturan-operasional §4.9 butir 1] dan akun lain
     * ditolak. Admin tanpa cabang ditolak `Gate::before`. Cabang tujuan dan praktik aktif diperiksa `StoreDoctorAssistantInviteRequest`.
     */
    public function createForDoctor(User $user, Doctor $doctor): Response
    {
        if (! $user->isBranchScopedAdmin()) {
            return Response::deny();
        }
        if (! $doctor->branches()->whereIn('branches.id', $user->adminBranches()->select('branches.id'))->exists()) {
            return Response::denyAsNotFound();
        }

        return $doctor->is_active ? Response::allow() : Response::deny();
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

    /**
     * Dokter pemilik, Admin pemegang cabang undangan (juga akun ganda Admin+dokter, D-251 butir 1), atau Superadmin [D-241 butir 1];
     * pemegang izin lain ditolak. Akun ganda yang bukan pemilik dan tidak memegang cabang undangan mendapat 404 seperti dokter lain.
     */
    public function revoke(User $user, DoctorAssistantInvite $invite): Response
    {
        if ($user->hasRole('superadmin')) {
            return Response::allow();
        }
        $ownsInvite = $this->viewAny($user) && $user->doctor()->whereKey($invite->doctor_id)->exists();
        if ($ownsInvite || ($user->hasRole('admin') && $user->administersBranch($invite->branch_id))) {
            return Response::allow();
        }

        return $user->hasRole('admin') || $this->viewAny($user) ? Response::denyAsNotFound() : Response::deny();
    }
}
