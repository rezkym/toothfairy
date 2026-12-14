<?php

namespace App\Actions\Admin;

use App\Support\Audit\AuditRetention;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Models\Activity;

/**
 * Pembersihan audit log lama [D-220 (4), D-451, D-602]: dipakai `activitylog:clean` lewat `config/activitylog.php`, sehingga jadwal
 * harian maupun perintah manual sama-sama memakai masa simpan per kelompok dan tidak pernah menghapus kelompok terkunci atau
 * kelompok yang diatur Selamanya (AGENTS.md: tanpa hard delete data medis). `$maxAgeInDays` (`--days` atau 365) hanya berlaku untuk
 * `log_name` kosong atau tak dikenal; kelompok yang dapat diatur selalu memakai pengaturannya (bawaan 1 tahun).
 */
class CleanAuditLogs extends CleanActivityLogAction
{
    /** Kelompok yang disimpan selamanya. */
    public const RETAINED_LOG_NAMES = AuditRetention::LOCKED;

    public function execute(int $maxAgeInDays, ?string $logName = null): int
    {
        $map = AuditRetention::stored();

        if ($logName !== null) {
            return $this->deleteGroup($logName, $maxAgeInDays, $map);
        }

        $deleted = 0;
        foreach (AuditRetention::CONFIGURABLE as $group) {
            $deleted += $this->deleteGroup($group, $maxAgeInDays, $map);
        }

        return $deleted + Activity::query()
            ->where('created_at', '<', $this->getCutOffDate($maxAgeInDays))
            // `NOT IN` saja melewatkan log_name NULL; log tanpa nama ikut aturan umum.
            ->where(fn (Builder $query) => $query->whereNull('log_name')->orWhereNotIn('log_name', AuditRetention::groups()))
            ->delete();
    }

    /** @param  array<string, int|null>  $map */
    private function deleteGroup(string $logName, int $maxAgeInDays, array $map): int
    {
        if (in_array($logName, self::RETAINED_LOG_NAMES, true)) {
            return 0;
        }

        if (in_array($logName, AuditRetention::CONFIGURABLE, true)) {
            $years = AuditRetention::yearsIn($map, $logName);
            if ($years === null) {
                return 0;
            }

            return $this->deleteOlderThan($logName, AuditRetention::days($years));
        }

        return $this->deleteOlderThan($logName, $maxAgeInDays);
    }

    private function deleteOlderThan(string $logName, int $days): int
    {
        return Activity::query()->where('created_at', '<', $this->getCutOffDate($days))->inLog($logName)->delete();
    }
}
