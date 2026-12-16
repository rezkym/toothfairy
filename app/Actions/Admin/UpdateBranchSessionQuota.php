<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\User;
use App\Support\BranchSessionQuotas;
use Illuminate\Support\Facades\DB;

/** Menyimpan kuota awal dan batas maksimal satu cabang; tanpa perubahan tidak menulis dan tidak mengaudit [D-624, D-625]. */
class UpdateBranchSessionQuota
{
    /**
     * @param  array{initial_capacity: int, max_capacity: int}  $quota
     */
    public function handle(Branch $branch, array $quota, User $actor): void
    {
        DB::transaction(function () use ($branch, $quota, $actor): void {
            // Baris kuota bisa belum ada, jadi yang dikunci baris cabang agar dua simpanan tidak saling menimpa.
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $before = BranchSessionQuotas::for($locked);

            if ($before === $quota) {
                return;
            }

            BranchSessionQuota::query()->updateOrCreate(['branch_id' => $locked->id], [...$quota, 'updated_by_user_id' => $actor->id]);

            activity('system-settings')->causedBy($actor)->withProperties([
                'branch_id' => $locked->id, 'before' => $before, 'after' => $quota,
            ])->log('update_branch_session_quota');
        });
    }
}
