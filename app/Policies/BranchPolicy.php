<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BranchPolicy
{
    /** Daftar cabang: Superadmin atau Admin cabang, dengan izin `branches.manage` [D-439]. */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['superadmin', 'admin']) && $user->can('branches.manage');
    }

    /** Membuat cabang: role Superadmin dan izinnya [D-439, D-578]; Admin tidak [D-242 butir 3a]. */
    public function create(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('branches.manage');
    }

    /** Superadmin semua cabang; Admin hanya cabangnya (cabang lain 404) [D-242 butir 3a, D-244 butir 2, D-439]. */
    public function update(User $user, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return $user->hasRole('superadmin') || $user->administersBranch($branch)
            ? Response::allow() : Response::denyAsNotFound();
    }

    /** Jam buka mingguan dan pengecualiannya: aturan yang sama dengan `update` [D-619, D-546]. */
    public function manageOpeningHours(User $user, Branch $branch): Response
    {
        return $this->update($user, $branch);
    }
}
