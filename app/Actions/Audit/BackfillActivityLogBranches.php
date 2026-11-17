<?php

namespace App\Actions\Audit;

use App\Support\Audit\BranchAuditScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Isi ulang baris cabang untuk catatan lama [D-244 butir 5]: hanya jenis P7 yang cabangnya pasti (A/B); idempoten (UNIQUE +
 * `insertOrIgnore`, hanya catatan yang belum punya baris); per batch 500; `medical-*` tidak tersentuh dan tidak ada yang dihapus.
 */
class BackfillActivityLogBranches
{
    public const BATCH = 500;

    public function __construct(private readonly ResolveActivityBranchIds $resolver) {}

    /** @return int jumlah baris penghubung yang ditambahkan */
    public function handle(): int
    {
        $added = 0;

        BranchAuditScope::constrainToAdminTypes(Activity::query())
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('activity_log_branches')->whereColumn('activity_log_branches.activity_log_id', 'activity_log.id'))
            ->chunkById(self::BATCH, function (Collection $logs) use (&$added): void {
                $rows = [];
                foreach ($logs as $log) {
                    foreach ($this->resolver->handle($log, certainOnly: true, verify: false) as $branchId) {
                        $rows[] = ['activity_log_id' => $log->getKey(), 'branch_id' => $branchId];
                    }
                }
                $existing = array_flip($this->resolver->existing(array_values(array_unique(array_column($rows, 'branch_id')))));
                $rows = array_values(array_filter($rows, fn (array $row): bool => isset($existing[$row['branch_id']])));
                if ($rows !== []) {
                    $added += DB::table('activity_log_branches')->insertOrIgnore($rows);
                }
            });

        return $added;
    }
}
