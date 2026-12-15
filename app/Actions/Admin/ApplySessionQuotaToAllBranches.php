<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Menerapkan satu pasang kuota ke semua cabang dalam satu transaksi; cabang yang nilainya sudah sama dilewati [D-623]. */
class ApplySessionQuotaToAllBranches
{
    public function __construct(private readonly UpdateBranchSessionQuota $updateBranchSessionQuota) {}

    /**
     * @param  array{initial_capacity: int, max_capacity: int}  $quota
     */
    public function handle(array $quota, User $actor): void
    {
        DB::transaction(function () use ($quota, $actor): void {
            foreach (Branch::query()->orderBy('id')->get() as $branch) {
                $this->updateBranchSessionQuota->handle($branch, $quota, $actor);
            }
        });
    }
}
