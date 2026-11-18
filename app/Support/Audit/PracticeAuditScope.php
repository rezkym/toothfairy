<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Satu sumber aturan jenis catatan audit yang berkaitan dengan praktik dokter [D-250]: dipakai penulisan pemetaan, backfill,
 * pembacaan dokter/asisten, dan validasi filter. Operasional untuk dokter dan asisten; `medical-*` hanya untuk dokter.
 */
final class PracticeAuditScope
{
    /** Log yang seluruh aksinya operasional praktik. */
    public const OPERATIONAL_LOG_NAMES = ['schedules', 'appointments', 'doctor-settings'];

    /** Log `access` yang tampil hanya untuk aksi ini (undangan/penugasan asisten, delegasi edit, status/cabang praktik). */
    public const ACCESS_LOG_NAME = 'access';

    public const ACCESS_ACTIONS = [
        'update_doctor_branch_status', 'update_doctor_branches',
        'create_assistant_invite', 'revoke_assistant_invite', 'accept_assistant_invite', 'complete_assignment_onboarding', 'revoke_assignment',
        'grant_medical_edit_delegation', 'revoke_medical_edit_delegation',
        'request_medical_edit_delegation', 'approve_medical_edit_delegation_request', 'reject_medical_edit_delegation_request',
    ];

    /**
     * Jenis log yang boleh dipilih asisten pada filter.
     *
     * @return list<string>
     */
    public static function operationalFilterLogNames(): array
    {
        return [self::ACCESS_LOG_NAME, ...self::OPERATIONAL_LOG_NAMES];
    }

    /**
     * Jenis log yang boleh dipilih dokter pada filter.
     *
     * @return list<string>
     */
    public static function doctorFilterLogNames(): array
    {
        return [...self::operationalFilterLogNames(), ...BranchAuditScope::NEVER_LOG_NAMES];
    }

    public static function isRecordedFor(Model $log): bool
    {
        return self::matches((string) $log->getAttribute('log_name'), (string) $log->getAttribute('description'));
    }

    public static function matches(string $logName, string $description): bool
    {
        return self::isOperational($logName, $description) || in_array($logName, BranchAuditScope::NEVER_LOG_NAMES, true);
    }

    public static function isOperational(string $logName, string $description): bool
    {
        return in_array($logName, self::OPERATIONAL_LOG_NAMES, true)
            || ($logName === self::ACCESS_LOG_NAME && in_array($description, self::ACCESS_ACTIONS, true));
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public static function constrainToOperational(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->whereIn('log_name', self::OPERATIONAL_LOG_NAMES)
            ->orWhere(fn (Builder $access) => $access->where('log_name', self::ACCESS_LOG_NAME)->whereIn('description', self::ACCESS_ACTIONS)));
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public static function constrainToDoctorTypes(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => self::constrainToOperational($inner)->orWhereIn('log_name', BranchAuditScope::NEVER_LOG_NAMES));
    }
}
