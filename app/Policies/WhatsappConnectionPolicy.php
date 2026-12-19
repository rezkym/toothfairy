<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class WhatsappConnectionPolicy
{
    /** Status dan paksa pairing ulang WhatsApp (rute lama): role Superadmin dan izin `whatsapp.manage` [D-439, D-577, D-578, D-583]. */
    public function manage(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('whatsapp.manage');
    }

    /** Halaman WhatsApp: Superadmin, atau Admin cabang untuk nomor cabangnya [D-880]. */
    public function view(User $user): Response
    {
        return $this->manage($user) || $this->isBranchAdmin($user) ? Response::allow() : Response::deny();
    }

    /** Nomor utama (OTP): hanya Superadmin; Admin cabang dan peran lain 403 [D-880]. */
    public function manageMain(User $user): Response
    {
        return $this->manage($user) ? Response::allow() : Response::deny();
    }

    /** Nomor satu cabang: Superadmin semua cabang; Admin cabang hanya cabangnya (cabang lain 404); peran lain 403 [D-444, D-880]. */
    public function manageBranch(User $user, Branch $branch): Response
    {
        if ($this->manage($user)) {
            return Response::allow();
        }

        if (! $this->isBranchAdmin($user)) {
            return Response::deny();
        }

        return $user->administersBranch($branch) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Admin cabang: role `admin` dengan izin `branches.manage` (Admin tanpa cabang sudah ditolak `Gate::before`) [D-244, D-625]. */
    private function isBranchAdmin(User $user): bool
    {
        return $user->hasRole('admin') && $user->can('branches.manage');
    }
}
