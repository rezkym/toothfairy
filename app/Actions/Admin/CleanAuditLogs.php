<?php

namespace App\Actions\Admin;

use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Models\Activity;

/**
 * Pembersihan audit log lama [D-220 (4)]: dipakai `activitylog:clean` lewat `config/activitylog.php`, sehingga jadwal harian
 * maupun perintah manual sama-sama tidak pernah menghapus log medis (AGENTS.md: tanpa hard delete data medis).
 */
class CleanAuditLogs extends CleanActivityLogAction
{
    /** Log yang disimpan selamanya. */
    public const RETAINED_LOG_NAMES = ['medical-records', 'medical-files'];

    protected function deleteOldActivities(string $cutOffDate, ?string $logName): int
    {
        return Activity::query()
            ->where('created_at', '<', $cutOffDate)
            // `NOT IN` saja melewatkan log_name NULL; log tanpa nama ikut aturan umum.
            ->where(fn (Builder $query) => $query->whereNull('log_name')->orWhereNotIn('log_name', self::RETAINED_LOG_NAMES))
            ->when($logName !== null, fn (Builder $query) => $query->inLog($logName))
            ->delete();
    }
}
