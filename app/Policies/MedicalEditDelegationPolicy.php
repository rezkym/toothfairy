<?php

namespace App\Policies;

use App\Models\MedicalEditDelegation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MedicalEditDelegationPolicy
{
    /** Tanpa bypass Superadmin/admin/asisten walau diberi permission [D-169, PRD §4.2]. */
    public function create(User $user): bool
    {
        return $user->hasRole('doctor') && $user->can('assistants.manage') && $user->doctor()->exists();
    }

    /** Hanya delegasi milik dokter itu, tanpa syarat assignment/praktik aktif agar tetap bisa dicabut [D-86, D-169]. */
    public function revoke(User $user, MedicalEditDelegation $delegation): Response
    {
        if (! $this->create($user)) {
            return Response::deny();
        }

        return $user->doctor()->whereKey($delegation->doctor_id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
