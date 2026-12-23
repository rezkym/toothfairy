<?php

namespace App\Support;

use App\Enums\SessionDelayAction;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\SessionDelayHistory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Riwayat pemicu dan penerima jadwal mundur (09-notifications/spec §4.11). */
final class SessionDelayNotice
{
    public static function isMinuteChanging(SessionDelayHistory $history): bool
    {
        return $history->action === SessionDelayAction::Set
            || ($history->action === SessionDelayAction::Changed && $history->old_minutes !== $history->new_minutes);
    }

    /**
     * @param  Collection<int, SessionDelayHistory>  $histories
     * @param  Collection<int, AppointmentSession>  $sessions  sesi terkunci dengan unserved_count dan cabang
     * @return list<int>
     */
    public static function currentHistoryIds(Collection $histories, Collection $sessions, CarbonInterface $now): array
    {
        $byId = $sessions->keyBy('id');
        // Perubahan alasan saja tidak menggantikan riwayat pemicu, pemasangan ulang dengan menit sama menggantikannya.
        $latest = SessionDelayHistory::query()->whereIn('appointment_session_id', $byId->keys())
            ->where(function (Builder $event): void {
                $event->whereIn('action', [SessionDelayAction::Set, SessionDelayAction::Removed])
                    ->orWhere(fn (Builder $change) => $change->where('action', SessionDelayAction::Changed)
                        ->where(fn (Builder $minutes) => $minutes->whereNull('old_minutes')->orWhereColumn('old_minutes', '<>', 'new_minutes')));
            })->groupBy('appointment_session_id')->selectRaw('appointment_session_id, max(id) as latest_id')
            ->pluck('latest_id', 'appointment_session_id');

        $current = [];
        foreach ($histories as $history) {
            $session = $byId->get($history->appointment_session_id);
            if ($session === null || ! self::isMinuteChanging($history) || $latest->get($session->id) !== $history->id) {
                continue;
            }
            $minutes = $session->activeDelayMinutes($now, (int) $session->getAttribute('unserved_count') > 0);
            if ($minutes !== null && $minutes === $history->new_minutes) {
                $current[] = $history->id;
            }
        }

        return $current;
    }

    /** @param Collection<int, covariant int> $sessionIds */
    public static function recipientCount(Collection $sessionIds): int
    {
        return $sessionIds->isEmpty() ? 0 : Appointment::query()->whereIn('appointment_session_id', $sessionIds)
            ->whereIn('status', AppointmentSession::DELAY_NOTICE_STATUSES)->count();
    }
}
