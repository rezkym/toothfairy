<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Satu sumber aturan jenis catatan audit yang berkaitan dengan cabang [D-244 butir 5, P7]: dipakai penulisan baris cabang, backfill,
 * pembacaan Admin cabang, dan validasi filter. Log `medical-*` tidak pernah diberi cabang dan tidak pernah tampil bagi Admin.
 * Mudah dipakai ulang oleh tampilan riwayat dokter/asisten kelak (T11.8).
 */
final class BranchAuditScope
{
    /** Log operasional yang tampil bagi Admin cabang (semua aksinya). */
    public const ADMIN_LOG_NAMES = ['access', 'medical-edit-rights', 'schedules', 'appointments', 'doctor-settings', 'branches'];

    /** Log `auth` yang tampil bagi Admin hanya untuk tindakan petugas ini. */
    public const AUTH_LOG_NAME = 'auth';

    public const ADMIN_AUTH_ACTIONS = ['issue_manual_password_reset', 'create_temporary_account'];

    /** Tidak pernah diberi cabang dan selalu disaring lagi saat dibaca [D-242 butir 3d]. */
    public const NEVER_LOG_NAMES = ['medical-records', 'medical-files'];

    /**
     * Jenis log yang boleh dipilih Admin pada filter.
     *
     * @return list<string>
     */
    public static function adminFilterLogNames(): array
    {
        return [...self::ADMIN_LOG_NAMES, self::AUTH_LOG_NAME];
    }

    /** Apakah catatan ini jenis yang diberi baris cabang (dan boleh tampil bagi Admin). */
    public static function isRecordedFor(Model $log): bool
    {
        return self::matches((string) $log->getAttribute('log_name'), (string) $log->getAttribute('description'));
    }

    public static function matches(string $logName, string $description): bool
    {
        if (in_array($logName, self::NEVER_LOG_NAMES, true)) {
            return false;
        }

        return in_array($logName, self::ADMIN_LOG_NAMES, true)
            || ($logName === self::AUTH_LOG_NAME && in_array($description, self::ADMIN_AUTH_ACTIONS, true));
    }

    /**
     * Batasi query `Activity` ke jenis yang boleh tampil bagi Admin cabang (selalu mengecualikan `medical-*`).
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public static function constrainToAdminTypes(Builder $query): Builder
    {
        return $query->whereNotIn('log_name', self::NEVER_LOG_NAMES)->where(fn (Builder $inner) => $inner
            ->whereIn('log_name', self::ADMIN_LOG_NAMES)
            ->orWhere(fn (Builder $auth) => $auth->where('log_name', self::AUTH_LOG_NAME)->whereIn('description', self::ADMIN_AUTH_ACTIONS)));
    }
}
