<?php

namespace App\Policies;

use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MedicalEditDelegationPolicy
{
    /** Riwayat asisten tetap terbaca ketika praktik nonaktif; gerbang onboarding global tetap berlaku [D-173]. */
    public function viewAny(User $user): bool
    {
        return $this->create($user) || $user->can('create', MedicalEditDelegationRequest::class);
    }

    /** Tanpa bypass Superadmin/admin/asisten walau diberi permission [D-169, domains/06-clinical-records/backend.md §4.2]. */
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
