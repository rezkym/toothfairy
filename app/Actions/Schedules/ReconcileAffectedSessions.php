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
use App\Support\SessionAttentionAssessment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/**
 * Sesi mendatang yang tidak lagi sesuai jadwal, pengecualian dokter, atau jam buka yang baru disimpan: yang kosong menjadi Dibatalkan, yang
 * berpasien ditandai `attention_reason` (domains/03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan; D-507, D-529, D-530).
 * Sesi bertanda yang penyebabnya dibatalkan oleh simpanan yang sama dinilai ulang lewat `SessionAttentionAssessment` dan penandanya
 * dikosongkan, atau diganti alasan lain yang masih berlaku (D-670, D-672); pengosongan tidak diaudit dan tidak menaikkan `queue_version`.
 * Pendaftaran tidak diubah dan tidak ada notifikasi.
 *
 * Pemanggil wajib sudah mengunci dokter lalu cabang sebelum bacaan biasa mana pun, menyimpan perubahannya di transaksi yang sama, dan
 * mengulang seluruh transaksi lewat `AffectedSessionsRetry` bila `AffectedSessionsBusy` dilempar (domains/03-schedule-sessions/data.md §3).
 */
class ReconcileAffectedSessions
{
    private const int MYSQL_LOCK_NOT_AVAILABLE = 3572;

    private const array OPENING_RELATIONS = ['openingHours', 'openingExceptions'];

    /** Alasan yang dipasang jadwal; dinilai ulang oleh jalur jadwal (D-670). */
    private const array SCHEDULE_REASONS = [SessionAttentionReason::PatternChanged, SessionAttentionReason::ScheduleDeactivated];

    public function __construct(
        private readonly BranchOpeningHours $branchOpeningHours,
        private readonly SessionAttentionAssessment $sessionAttentionAssessment,
    ) {}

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

            return $schedule !== null && $this->sessionAttentionAssessment->hasLostIssuedSlot($schedule, $session);
        });
        // Sesi jadwal yang polanya berubah, bertanda karena jadwal, dan slot terbitnya kini ada lagi di pola: dinilai ulang.
        $marked = $sessions->filter(fn (AppointmentSession $session): bool => in_array($session->attention_reason, self::SCHEDULE_REASONS, true)
            && $changedSchedules->contains('id', $session->practice_schedule_id) && ! in_array($session->id, $mismatched->modelKeys(), true));

        $this->apply([
            [SessionAttentionReason::ScheduleDeactivated, $sessions->whereIn('practice_schedule_id', $deactivatedIds)],
            [SessionAttentionReason::PatternChanged, $mismatched],
        ], $actor, $this->reassess($marked, $changedSchedules->pluck('branch')->keyBy('id')));
    }

    /**
     * Pengecualian dokter yang baru ditambah atau dipindah tanggalnya: sesi hasil jadwal dokter itu di cabang itu pada tanggal lokal barunya.
     * Bila tanggalnya dipindah, sesi bertanda `doctor_exception` pada tanggal lokal lamanya dinilai ulang (D-670).
     *
     * @param  string|null  $movedFromDate  tanggal lama (`Y-m-d`) pengecualian yang dipindah, null bila pengecualian baru
     *
     * @throws AffectedSessionsBusy
     */
    public function handleDoctorException(ScheduleException $exception, Branch $branch, User $actor, ?string $movedFromDate = null): void
    {
        $resolved = [];
        if ($movedFromDate !== null) {
            $marked = $this->doctorSessionsOn($exception, $branch, $movedFromDate)->where('attention_reason', SessionAttentionReason::DoctorException)->get();
            $resolved = $this->reassess($marked, collect([$branch->loadMissing(self::OPENING_RELATIONS)])->keyBy('id'));
        }

        $this->apply([[SessionAttentionReason::DoctorException, $this->doctorSessionsOn($exception, $branch, $exception->date->toDateString())->get()]], $actor, $resolved);
    }

    /**
     * @param  string  $date  tanggal lokal cabang (`Y-m-d`)
     * @return Builder<AppointmentSession>
     */
    private function doctorSessionsOn(ScheduleException $exception, Branch $branch, string $date): Builder
    {
        $day = CarbonImmutable::parse($date, $branch->timezone);

        return $this->upcoming()->where('doctor_id', $exception->doctor_id)->where('branch_id', $branch->id)->whereNotNull('practice_schedule_id')
            ->where('starts_at', '>=', ClinicClock::toUtc($day))->where('starts_at', '<', ClinicClock::toUtc($day->addDay()));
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
        $upcoming = $this->upcoming()->where('branch_id', $after->id)->get();
        $affected = $upcoming->filter(fn (AppointmentSession $session): bool => $this->branchOpeningHours->isNarrowedOn($before, $after, ClinicClock::toBranchTimezone($session->starts_at, $after->timezone))
            && $this->sessionAttentionAssessment->isOutsideOpeningHours($session, $after));
        // Sesi bertanda jam buka yang tidak terkena lagi dinilai ulang (D-670); begitu pula yang bertanda pattern_changed dan belum digeser,
        // karena slot terbitnya bisa dianggap hilang hanya akibat tanggalnya tutup (D-672, D-681). Alasan lain bukan urusan jalur ini.
        $marked = $upcoming->filter(fn (AppointmentSession $session): bool => ($session->attention_reason === SessionAttentionReason::OutsideOpeningHours
            || ($session->attention_reason === SessionAttentionReason::PatternChanged && ! $this->sessionAttentionAssessment->isShiftedFromIssuedSlot($session)))
            && ! in_array($session->id, $affected->modelKeys(), true));
        $resolved = $this->reassess($marked, collect([$after])->keyBy('id'));
        // Sesi dokter yang baru muncul sesudah daftar dokter dibaca: kunci dokternya harus diambil sebelum cabang, jadi mulai dari awal.
        $doctorIds = $affected->pluck('doctor_id')->merge(array_map(fn (array $pair): int => $pair[0]->doctor_id, $resolved));
        if ($doctorIds->diff($lockedDoctorIds)->isNotEmpty()) {
            throw new AffectedSessionsBusy;
        }

        $this->apply([[SessionAttentionReason::OutsideOpeningHours, $affected]], $actor, $resolved);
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

    /**
     * @param  list<array{SessionAttentionReason, Collection<int, AppointmentSession>}>  $groups  sesi terkena per alasan, tanpa sesi yang sama di dua alasan
     * @param  list<array{AppointmentSession, SessionAttentionReason|null}>  $resolved  sesi bertanda yang penandanya berubah (null = dikosongkan), disjoint dari `$groups`
     */
    private function apply(array $groups, User $actor, array $resolved = []): void
    {
        $this->lock(array_merge(array_merge(...array_map(fn (array $group): array => $group[1]->all(), $groups)), array_column($resolved, 0)));
        foreach ($groups as [$reason, $sessions]) {
            [$occupied, $empty] = $sessions->partition(fn (AppointmentSession $session): bool => (bool) $session->getAttribute('has_patients'));
            if ($occupied->isNotEmpty()) {
                AppointmentSession::query()->whereKey($occupied->modelKeys())->update(['attention_reason' => $reason]);
            }
            if ($empty->isNotEmpty()) {
                $this->cancel($empty, $reason, $actor);
            }
        }
        // Tanpa catatan aktivitas dan tanpa `queue_version`, sama dengan pemasangan penanda (D-686).
        foreach (collect($resolved)->groupBy(fn (array $pair): string => $pair[1]->value ?? '') as $reasonValue => $pairs) {
            AppointmentSession::query()->whereKey($pairs->map(fn (array $pair): int => $pair[0]->id)->all())->update(['attention_reason' => $reasonValue === '' ? null : $reasonValue]);
        }
    }

    /**
     * Menilai ulang sesi bertanda yang penyebabnya mungkin batal (D-670, D-672): satu query jadwal dan satu query pengecualian dokter,
     * hanya bila ada sesi hasil jadwal yang dinilai.
     *
     * @param  BaseCollection<int, AppointmentSession>  $marked
     * @param  BaseCollection<int, Branch>  $branches  cabang menurut id, memuat `openingHours` dan `openingExceptions` sesudah perubahan
     * @return list<array{AppointmentSession, SessionAttentionReason|null}> hanya sesi yang penandanya berubah
     */
    private function reassess(BaseCollection $marked, BaseCollection $branches): array
    {
        $scheduled = $marked->whereNotNull('practice_schedule_id');
        $schedules = $scheduled->isEmpty() ? collect() : PracticeSchedule::query()->whereKey($scheduled->pluck('practice_schedule_id')->unique()->all())->get()->keyBy('id');
        $exceptionDates = $scheduled->isEmpty() ? collect() : ScheduleException::query()
            ->whereIn('doctor_id', $scheduled->pluck('doctor_id')->unique()->all())->whereIn('branch_id', $scheduled->pluck('branch_id')->unique()->all())->get()
            ->groupBy(fn (ScheduleException $exception): string => $exception->doctor_id.':'.$exception->branch_id)
            ->map(fn (BaseCollection $exceptions): array => $exceptions->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all());

        $changed = [];
        foreach ($marked as $session) {
            $branch = $branches->get($session->branch_id);
            $schedule = $session->practice_schedule_id === null ? null : $schedules->get($session->practice_schedule_id)?->setRelation('branch', $branch);
            $reason = $this->sessionAttentionAssessment->currentReason($session, $branch, $schedule, $exceptionDates->get($session->doctor_id.':'.$session->branch_id, []));
            if ($reason !== $session->attention_reason) {
                $changed[] = [$session, $reason];
            }
        }

        return $changed;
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
