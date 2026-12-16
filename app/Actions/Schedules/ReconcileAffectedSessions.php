<?php

namespace App\Actions\Schedules;

use App\Enums\SessionAttentionReason;
use App\Enums\SessionState;
use App\Exceptions\AffectedSessionsBusy;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\BranchOpeningHours;
use App\Support\ClinicClock;
use App\Support\PracticeScheduleSlots;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Sesi mendatang yang tidak lagi sesuai jadwal, pengecualian dokter, atau jam buka yang baru disimpan: yang kosong menjadi Dibatalkan, yang
 * berpasien ditandai `attention_reason` (domains/03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan; D-507, D-529, D-530).
 * Pendaftaran tidak diubah dan tidak ada notifikasi.
 *
 * Pemanggil wajib sudah mengunci dokter lalu cabang sebelum bacaan biasa mana pun, menyimpan perubahannya di transaksi yang sama, dan
 * mengulang seluruh transaksi lewat `AffectedSessionsRetry` bila `AffectedSessionsBusy` dilempar (domains/03-schedule-sessions/data.md §3).
 */
class ReconcileAffectedSessions
{
    private const int MYSQL_LOCK_NOT_AVAILABLE = 3572;

    public function __construct(private readonly BranchOpeningHours $branchOpeningHours) {}

    /**
     * Jadwal yang baru disimpan: dinonaktifkan mengenai semua sesi mendatangnya; pola berubah atau diaktifkan kembali mengenai sesi yang slot
     * terbitnya tidak ada lagi di pola sekarang. Jadwal baru dan perubahan lain tidak mengenai apa pun.
     *
     * @param  iterable<PracticeSchedule>  $savedSchedules
     *
     * @throws AffectedSessionsBusy
     */
    public function handleSchedules(iterable $savedSchedules, User $actor): void
    {
        $deactivatedIds = [];
        $changed = [];
        foreach ($savedSchedules as $schedule) {
            if ($schedule->wasRecentlyCreated) {
                continue;
            }
            if (! $schedule->is_active && $schedule->wasChanged('is_active')) {
                $deactivatedIds[] = $schedule->id;
            } elseif ($schedule->hasNewSlots()) {
                $changed[] = $schedule;
            }
        }
        if ($deactivatedIds === [] && $changed === []) {
            return;
        }

        $changedSchedules = (new Collection($changed))->loadMissing(['branch.openingHours', 'branch.openingExceptions']);
        $sessions = $this->upcoming()->whereIn('practice_schedule_id', [...$deactivatedIds, ...$changedSchedules->modelKeys()])->get();
        $mismatched = $sessions->filter(function (AppointmentSession $session) use ($changedSchedules): bool {
            $schedule = $changedSchedules->find($session->practice_schedule_id);

            return $schedule !== null && ! PracticeScheduleSlots::stillHasIssuedSlot($schedule, $session);
        });

        $this->apply([
            [SessionAttentionReason::ScheduleDeactivated, $sessions->whereIn('practice_schedule_id', $deactivatedIds)],
            [SessionAttentionReason::PatternChanged, $mismatched],
        ], $actor);
    }

    /**
     * Pengecualian dokter yang baru ditambah atau dipindah tanggalnya: sesi hasil jadwal dokter itu di cabang itu pada tanggal lokal barunya.
     *
     * @throws AffectedSessionsBusy
     */
    public function handleDoctorException(ScheduleException $exception, Branch $branch, User $actor): void
    {
        $date = CarbonImmutable::parse($exception->date->toDateString(), $branch->timezone);
        $sessions = $this->upcoming()->where('doctor_id', $exception->doctor_id)->where('branch_id', $branch->id)->whereNotNull('practice_schedule_id')
            ->where('starts_at', '>=', ClinicClock::toUtc($date))->where('starts_at', '<', ClinicClock::toUtc($date->addDay()))->get();

        $this->apply([[SessionAttentionReason::DoctorException, $sessions]], $actor);
    }

    /**
     * Jam buka cabang yang baru disimpan: semua sesi mendatang, manual maupun hasil jadwal, yang di luar jam buka baru pada tanggal lokal yang
     * jam bukanya menyempit.
     *
     * @param  Branch  $before  cabang dengan `openingHours` dan `openingExceptions` sebelum perubahan
     * @param  Branch  $after  cabang yang sama dengan kedua relasi itu sesudah perubahan
     * @param  list<int>  $lockedDoctorIds
     *
     * @throws AffectedSessionsBusy
     */
    public function handleOpeningHours(Branch $before, Branch $after, array $lockedDoctorIds, User $actor): void
    {
        $sessions = $this->upcoming()->where('branch_id', $after->id)->get()->filter(function (AppointmentSession $session) use ($before, $after): bool {
            $start = ClinicClock::toBranchTimezone($session->starts_at, $after->timezone);
            $end = ClinicClock::toBranchTimezone($session->ends_at, $after->timezone);

            return $this->branchOpeningHours->isNarrowedOn($before, $after, $start)
                && ! $this->branchOpeningHours->forLoadedDate($after, $start)->contains($start->format('H:i'), $end->format('H:i'));
        });
        // Sesi dokter yang baru muncul sesudah daftar dokter dibaca: kunci dokternya harus diambil sebelum cabang, jadi mulai dari awal.
        if ($sessions->pluck('doctor_id')->diff($lockedDoctorIds)->isNotEmpty()) {
            throw new AffectedSessionsBusy;
        }

        $this->apply([[SessionAttentionReason::OutsideOpeningHours, $sessions]], $actor);
    }

    /**
     * Dibaca tanpa kunci bersama `queue_version`; kebenarannya dipastikan `lock`.
     *
     * @return Builder<AppointmentSession>
     */
    private function upcoming(): Builder
    {
        return AppointmentSession::query()->where('starts_at', '>', CarbonImmutable::now('UTC'))->where('state', '!=', SessionState::Cancelled)
            ->withExists(['appointments as has_patients' => $this->filterConsumingCapacity(...)])->orderBy('id');
    }

    /** @param Builder<Appointment> $appointments */
    private function filterConsumingCapacity(Builder $appointments): void
    {
        $appointments->consumingCapacity();
    }

    /** @param list<array{SessionAttentionReason, Collection<int, AppointmentSession>}> $groups sesi terkena per alasan, tanpa sesi yang sama di dua alasan */
    private function apply(array $groups, User $actor): void
    {
        $this->lock(array_merge(...array_map(fn (array $group): array => $group[1]->all(), $groups)));
        foreach ($groups as [$reason, $sessions]) {
            [$occupied, $empty] = $sessions->partition(fn (AppointmentSession $session): bool => (bool) $session->getAttribute('has_patients'));
            if ($occupied->isNotEmpty()) {
                AppointmentSession::query()->whereKey($occupied->modelKeys())->update(['attention_reason' => $reason]);
            }
            if ($empty->isNotEmpty()) {
                $this->cancel($empty, $reason, $actor);
            }
        }
    }

    /**
     * Semua sesi terkena dikunci sekaligus urut id tanpa menunggu: pendaftaran walk-in akun sementara memegang sesi lalu meminta kunci bersama
     * cabang lewat catatan aktivitasnya, jadi menunggu sesi sambil memegang cabang (jalur jam buka) akan saling menunggu.
     * `queue_version` yang berbeda berarti pendaftaran atau sesinya berubah sejak dibaca.
     *
     * @param  array<int, AppointmentSession>  $sessions
     */
    private function lock(array $sessions): void
    {
        if ($sessions === []) {
            return;
        }

        $readVersions = collect($sessions)->mapWithKeys(fn (AppointmentSession $session): array => [$session->id => (int) $session->queue_version])->sortKeys();
        try {
            $lockedVersions = AppointmentSession::query()->whereKey($readVersions->keys()->all())->orderBy('id')->lock('for update nowait')
                ->pluck('queue_version', 'id')->map(fn (mixed $version): int => (int) $version);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === self::MYSQL_LOCK_NOT_AVAILABLE) {
                throw new AffectedSessionsBusy(previous: $exception);
            }

            throw $exception;
        }
        if ($lockedVersions->all() !== $readVersions->all()) {
            throw new AffectedSessionsBusy;
        }
    }

    /** @param Collection<int, AppointmentSession> $sessions */
    private function cancel(Collection $sessions, SessionAttentionReason $reason, User $actor): void
    {
        AppointmentSession::query()->whereKey($sessions->modelKeys())
            ->update(['state' => SessionState::Cancelled, 'queue_version' => DB::raw('queue_version + 1')]);
        foreach ($sessions as $session) {
            $before = $session->auditValues();
            activity('schedules')->causedBy($actor)->performedOn($session)->withProperties([
                'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id, 'reason' => $reason->value,
                'before' => $before, 'after' => array_replace($before, ['state' => SessionState::Cancelled->value]),
            ])->log('auto_cancel_session');
        }
    }
}
