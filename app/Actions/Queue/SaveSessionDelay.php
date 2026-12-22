<?php

namespace App\Actions\Queue;

use App\Enums\BranchTimezone;
use App\Enums\SessionDelayAction;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\SessionDelayLimit;
use App\Support\SessionDelayNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;

/**
 * Memasang atau mengubah jadwal mundur sesi, bila dicentang juga ke sesi berikutnya dokter itu hari ini (domains/03-schedule-sessions/spec.md
 * §Jadwal mundur; domains/03-schedule-sessions/data.md §1, §3; D-705, D-706, D-711, D-712). Satu transaksi: kunci bersama dokter, lalu semua
 * sesi dalam satu SELECT urut id, baru bacaan biasa. Sesi asal yang ditolak membatalkan semuanya; sesi berikutnya yang tidak memenuhi syarat
 * dilewati dan dihitung, yang di luar hak pelaku dilewati tanpa dihitung.
 *
 * @phpstan-type DelayInput array{minutes: int, reason: SessionDelayReason, note: ?string, apply_to_following: bool}
 */
class SaveSessionDelay
{
    public function __construct(
        private readonly EnsureSessionAllowsQueueAction $sessionGuard,
        private readonly SessionDelayLimit $delayLimit,
    ) {}

    /**
     * @param  DelayInput  $delay
     * @return array{saved_following: int, skipped_following: int, notice_history_ids: list<int>, notice_recipient_count: int}
     */
    public function handle(AppointmentSession $session, array $delay, User $actor): array
    {
        // Dibaca sebelum transaksi; bacaan biasa di luar transaksi tidak membuka snapshot.
        $stored = AppointmentSession::query()->with('branch')->findOrFail($session->id);
        $followingIds = $delay['apply_to_following'] ? $this->followingSessions($stored)->modelKeys() : [];

        return DB::transaction(function () use ($stored, $followingIds, $delay, $actor): array {
            Doctor::query()->whereKey($stored->doctor_id)->sharedLock()->firstOrFail();
            $sessions = AppointmentSession::query()->whereKey([$stored->id, ...$followingIds])->orderBy('id')->lockForUpdate()->get();
            $sessions->load(['doctor', 'branch'])->loadCount(AppointmentSession::unservedCount());
            $origin = $sessions->findOrFail($stored->id);
            Gate::forUser($actor)->authorize('manageDelay', $origin);
            $this->ensureCanSave($origin, $delay['minutes']);
            $first = $this->save($origin, $delay, $actor);
            $following = $this->saveFollowing($sessions->except([$origin->id]), $delay, $actor);
            $historyIds = [];
            $sessionIds = [];
            foreach ([$first, ...$following['histories']] as $history) {
                if ($history !== null && SessionDelayNotice::isMinuteChanging($history)) {
                    $historyIds[] = $history->id;
                    $sessionIds[] = $history->appointment_session_id;
                }
            }

            return [
                'saved_following' => $following['saved_following'],
                'skipped_following' => $following['skipped_following'],
                'notice_history_ids' => $historyIds,
                'notice_recipient_count' => SessionDelayNotice::recipientCount(collect($sessionIds)),
            ];
        });
    }

    /**
     * Sesi berikutnya dokter yang sama hari itu: mulai sesudah sesi ini, tanggal lokal cabangnya sama dengan tanggal lokal sesi ini, belum lewat
     * `ends_at`, dan bukan Dibatalkan. Dibaca tanpa kunci; dipakai juga `delayForm` halaman antrean.
     *
     * @return Collection<int, AppointmentSession>
     */
    public function followingSessions(AppointmentSession $session): Collection
    {
        $session->loadMissing('branch');
        $date = ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString();

        return AppointmentSession::query()->with(['doctor', 'branch'])
            ->where('doctor_id', $session->doctor_id)->where('starts_at', '>', $session->starts_at)
            ->where('ends_at', '>', now('UTC'))->where('state', '!=', SessionState::Cancelled)
            ->where(function (Builder $sameDate) use ($date): void {
                // Tiap zona cabang punya tengah malamnya sendiri; zona dari `BranchTimezone` seperti `scopeStartingFromToday`.
                foreach (BranchTimezone::values() as $timezone) {
                    $dayStart = ClinicClock::toUtc(CarbonImmutable::parse($date, $timezone));
                    $sameDate->orWhere(fn (Builder $local) => $local->whereHas('branch', fn (Builder $branch) => $branch->where('timezone', $timezone))
                        ->where('starts_at', '>=', $dayStart)->where('starts_at', '<', $dayStart->addDay()));
                }
            })->orderBy('starts_at')->orderBy('id')->get();
    }

    /** Alasan jadwal mundur tidak dapat dipasang pada sesi ini, atau null; dipakai juga keterangan tombol di halaman antrean. */
    public function blockedReason(AppointmentSession $session, bool $hasUnservedAppointments): ?string
    {
        return match (true) {
            ! $this->sessionGuard->allowsQueueActions($session) => Lang::string('queue.session_cancelled'),
            ! $session->isOnSessionDay(now('UTC')) => Lang::string('queue.delay.outside_session_day'),
            ! $hasUnservedAppointments => Lang::string('queue.delay.no_patient'),
            default => null,
        };
    }

    private function ensureCanSave(AppointmentSession $session, int $minutes): void
    {
        $blockedReason = $this->blockedReason($session, $this->hasUnserved($session));
        if ($blockedReason !== null) {
            throw ValidationException::withMessages(['status' => $blockedReason]);
        }

        $maxMinutes = $this->delayLimit->forSession($session);
        if ($minutes > $maxMinutes) {
            throw ValidationException::withMessages(['minutes' => trans('queue.delay.minutes_max', ['max' => $maxMinutes])]);
        }
    }

    /**
     * @param  Collection<int, AppointmentSession>  $sessions
     * @param  DelayInput  $delay
     * @return array{saved_following: int, skipped_following: int, histories: list<SessionDelayHistory>}
     */
    private function saveFollowing(Collection $sessions, array $delay, User $actor): array
    {
        $result = ['saved_following' => 0, 'skipped_following' => 0, 'histories' => []];
        foreach ($sessions as $session) {
            // D-711: sesi di luar hak pelaku tidak disentuh dan tidak disebut.
            if (Gate::forUser($actor)->denies('manageDelay', $session)) {
                continue;
            }

            if ($this->blockedReason($session, $this->hasUnserved($session)) !== null || $delay['minutes'] > $this->delayLimit->forSession($session)) {
                $result['skipped_following']++;

                continue;
            }

            $history = $this->save($session, $delay, $actor);
            if ($history !== null) {
                $result['histories'][] = $history;
            }
            $result['saved_following']++;
        }

        return $result;
    }

    /** `unserved_count` dihitung di bawah kunci sesi, dalam satu query untuk semua sesi. */
    private function hasUnserved(AppointmentSession $session): bool
    {
        return (int) $session->getAttribute('unserved_count') > 0;
    }

    /** @param  DelayInput  $delay */
    private function save(AppointmentSession $session, array $delay, User $actor): ?SessionDelayHistory
    {
        $active = $session->activeDelayMinutes(now('UTC'), $this->hasUnserved($session));
        // D-706: isi yang sama persis dengan tanda aktif tidak menulis kolom, riwayat, maupun versi.
        if ($active !== null && $session->delay_minutes === $delay['minutes'] && $session->delay_reason === $delay['reason'] && $session->delay_note === $delay['note']) {
            return null;
        }

        $history = $session->delayHistories()->create([
            'action' => $active === null ? SessionDelayAction::Set : SessionDelayAction::Changed,
            'old_minutes' => $active, 'new_minutes' => $delay['minutes'], 'reason' => $delay['reason'], 'note' => $delay['note'],
            'actor_user_id' => $actor->id, 'applied_to_following_sessions' => $delay['apply_to_following'],
        ]);
        // D-712: pelaku dan jam = simpanan terakhir.
        $session->forceFill([
            'delay_minutes' => $delay['minutes'], 'delay_reason' => $delay['reason'], 'delay_note' => $delay['note'],
            'delay_set_by_user_id' => $actor->id, 'delay_set_at' => now('UTC'),
        ]);
        $session->queue_version++;
        $session->save();

        return $history;
    }
}
