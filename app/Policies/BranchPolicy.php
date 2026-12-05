<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('branches.manage');
    }

    /** Membuat cabang: Superadmin dan pemegang izin non-Admin [D-244 P4]; Admin tidak [D-242 butir 3a]. */
    public function create(User $user): bool
    {
        return $this->viewAny($user) && ! $user->isBranchScopedAdmin();
    }

    /** Admin hanya cabangnya (cabang lain 404); pemegang izin non-Admin dan Superadmin tidak berubah [D-242 butir 3a, D-244 butir 2]. */
    public function update(User $user, Branch $branch): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return ! $user->isBranchScopedAdmin() || $user->administersBranch($branch)
            ? Response::allow() : Response::denyAsNotFound();
    }
}
