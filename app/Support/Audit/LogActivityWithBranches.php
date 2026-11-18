<?php

namespace App\Support\Audit;

use App\Actions\Audit\ResolveActivityBranchIds;
use App\Actions\Audit\ResolveActivityPracticePairs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Models\Activity;

/**
 * Menulis catatan audit lalu baris cabangnya di titik yang sama [D-244 butir 5, config `activitylog.actions.log_activity`]:
 * penulis log (`activity(...)->log(...)`) tidak berubah dan baris cabang ikut transaksi penulis (rollback membatalkan keduanya).
 * Baris cabang hanya untuk jenis di `BranchAuditScope` (`medical-*` tidak pernah); baris praktik dokter [D-250] hanya untuk jenis
 * di `PracticeAuditScope`.
 */
class LogActivityWithBranches extends LogActivityAction
{
    protected function save(Model $activity): void
    {
        parent::save($activity);

        if (! $activity->exists) {
            return;
        }

        /** @var Activity $activity */
        $this->saveBranches($activity);
        $this->savePractices($activity);
    }

    private function saveBranches(Activity $activity): void
    {
        if (! BranchAuditScope::isRecordedFor($activity)) {
            return;
        }

        $branchIds = app(ResolveActivityBranchIds::class)->handle($activity);
        if ($branchIds === []) {
            return;
        }

        DB::table('activity_log_branches')->insertOrIgnore(array_map(
            fn (int $branchId): array => ['activity_log_id' => $activity->getKey(), 'branch_id' => $branchId],
            $branchIds,
        ));
    }

    /** Pemetaan praktik dokter [D-250]: satu kali per catatan (UNIQUE tidak mencegah duplikat saat cabang NULL). */
    private function savePractices(Activity $activity): void
    {
        if (! PracticeAuditScope::isRecordedFor($activity)) {
            return;
        }

        $pairs = app(ResolveActivityPracticePairs::class)->handle($activity);
        if ($pairs !== []) {
            DB::table('activity_log_practices')->insert(array_map(fn (array $pair): array => ['activity_log_id' => $activity->getKey(), ...$pair], $pairs));
        }
    }
}
