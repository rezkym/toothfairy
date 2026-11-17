<?php

namespace App\Support\Audit;

use App\Actions\Audit\ResolveActivityBranchIds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Models\Activity;

/**
 * Menulis catatan audit lalu baris cabangnya di titik yang sama [D-244 butir 5, config `activitylog.actions.log_activity`]:
 * penulis log (`activity(...)->log(...)`) tidak berubah dan baris cabang ikut transaksi penulis (rollback membatalkan keduanya).
 * Hanya jenis di `BranchAuditScope` yang diberi baris; `medical-*` tidak pernah.
 */
class LogActivityWithBranches extends LogActivityAction
{
    protected function save(Model $activity): void
    {
        parent::save($activity);

        if (! $activity->exists || ! BranchAuditScope::isRecordedFor($activity)) {
            return;
        }

        /** @var Activity $activity */
        $branchIds = app(ResolveActivityBranchIds::class)->handle($activity);
        if ($branchIds === []) {
            return;
        }

        DB::table('activity_log_branches')->insertOrIgnore(array_map(
            fn (int $branchId): array => ['activity_log_id' => $activity->getKey(), 'branch_id' => $branchId],
            $branchIds,
        ));
    }
}
