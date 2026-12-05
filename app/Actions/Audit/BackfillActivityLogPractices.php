<?php

namespace App\Actions\Audit;

use App\Support\Audit\PracticeAuditScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Isi ulang pemetaan praktik untuk catatan lama [D-250]: hanya catatan jenis D-250 yang BELUM punya baris sama sekali
 * (UNIQUE tidak melindungi baris dengan cabang NULL, jadi idempotensi bertumpu pada `whereNotExists`); per batch 500; sumbernya
 * tersimpan di catatan atau tidak berubah. Tidak ada yang dihapus.
 */
class BackfillActivityLogPractices
{
    public const BATCH = 500;

    public function __construct(private readonly ResolveActivityPracticePairs $resolver) {}

    /** @return int jumlah baris pemetaan yang ditambahkan */
    public function handle(): int
    {
        $added = 0;

        Activity::query()
            ->where(fn (Builder $types) => PracticeAuditScope::constrainToDoctorTypes($types))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('activity_log_practices')->whereColumn('activity_log_practices.activity_log_id', 'activity_log.id'))
            ->chunkById(self::BATCH, function (Collection $logs) use (&$added): void {
                $rows = [];
                foreach ($logs as $log) {
                    foreach ($this->resolver->handle($log) as $pair) {
                        $rows[] = ['activity_log_id' => $log->getKey(), ...$pair];
                    }
                }
                if ($rows !== []) {
                    DB::table('activity_log_practices')->insert($rows);
                    $added += count($rows);
                }
            });

        return $added;
    }
}
