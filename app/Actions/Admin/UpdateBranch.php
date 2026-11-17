<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateBranch
{
    /** Field yang dapat diubah; Admin cabang hanya nama dan alamat [D-244 P2]. */
    public const FIELDS = ['name', 'address', 'timezone', 'is_active'];

    public const ADMIN_FIELDS = ['name', 'address'];

    /** @param array<string, mixed> $attributes */
    public function handle(Branch $branch, array $attributes, User $actor): Branch
    {
        return DB::transaction(function () use ($branch, $attributes, $actor): Branch {
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $before = $locked->auditValues();
            $allowed = $actor->isBranchScopedAdmin() ? self::ADMIN_FIELDS : self::FIELDS;

            $locked->update(Arr::only($attributes, $allowed));
            $after = $locked->refresh()->auditValues();

            if ($before !== $after) {
                activity('branches')->causedBy($actor)->performedOn($locked)->withProperties([
                    'branch_id' => $locked->id, 'before' => $before, 'after' => $after,
                ])->log('update_branch');
            }

            return $locked;
        });
    }
}
