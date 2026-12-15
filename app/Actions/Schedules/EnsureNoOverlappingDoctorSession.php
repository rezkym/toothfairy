<?php

namespace App\Actions\Schedules;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Support\ClinicClock;
use App\Support\DoctorStoredSessions;
use App\Support\OccupiedTimes;
use App\Support\OverlappingSessionTime;
use App\Support\PracticeScheduleSlots;
use App\Support\ScheduleSlot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Satu dokter tidak boleh berada di dua sesi pada jam yang sama, di cabang mana pun (domains/03-schedule-sessions/spec.md §4). Pembanding:
 * sesi tersimpan yang tidak Dibatalkan, dan slot jadwal aktif yang masih akan terbit. Pesan tidak menyebut cabang atau jam sesi lain.
 *
 * Pemanggil wajib sudah mengunci baris dokter sebagai query pertama transaksinya, menyimpan perubahannya, dan memeriksa hak pelaku.
 */
class EnsureNoOverlappingDoctorSession
{
    /** @throws ValidationException */
    public function handleSchedule(PracticeSchedule $schedule): void
    {
        $message = $this->scheduleMessage($schedule);
        if ($message !== null) {
            throw ValidationException::withMessages(['start_time' => $message]);
        }
    }

    /** Pesan bentrok jadwal yang baru disimpan, atau null bila slotnya tidak berubah atau tidak bentrok. */
    public function scheduleMessage(PracticeSchedule $schedule): ?string
    {
        if (! $schedule->hasNewSlots()) {
            return null;
        }

        $issuable = $this->issuableSchedules($schedule->doctor_id);
        $current = $issuable->find($schedule->id);
        // Jadwal pada praktik nonaktif tidak akan terbit.
        if ($current === null) {
            return null;
        }

        $clash = $this->firstClash($current, PracticeScheduleSlots::untilHorizon($current), $issuable, $this->storedSessions($schedule->doctor_id));

        if ($clash === null) {
            return null;
        }

        return __('schedules.overlap', ['date' => ClinicClock::sessionDate($clash->startsAt, $current->branch->timezone)]);
    }

    /**
     * Tanggal pengecualian dipindah dari `$previousDate` (Y-m-d): slot jadwal dokter-cabang itu di tanggal lama terbuka lagi.
     *
     * @throws ValidationException
     */
    public function handleReopenedDate(ScheduleException $exception, string $previousDate): void
    {
        $issuable = $this->issuableSchedules($exception->doctor_id);
        $stored = $this->storedSessions($exception->doctor_id);
        foreach ($issuable->where('branch_id', $exception->branch_id) as $schedule) {
            $date = CarbonImmutable::parse($previousDate, $schedule->branch->timezone);
            if ($this->firstClash($schedule, PracticeScheduleSlots::between($schedule, $date, $date), $issuable, $stored) !== null) {
                throw ValidationException::withMessages(['date' => trans('schedules.exception_overlap', [
                    'date' => ClinicClock::sessionDate($date, $schedule->branch->timezone),
                ])]);
            }
        }
    }

    /**
     * Sesi manual baru, ubah jam atau tanggal, dan buka kembali. Dipanggil sebelum sesi disimpan, sehingga slot asalnya masih tercatat terbit.
     *
     * @throws ValidationException
     */
    public function handleSession(AppointmentSession $session): void
    {
        $overlapsStored = AppointmentSession::query()->where('doctor_id', $session->doctor_id)->where('state', '!=', SessionState::Cancelled)
            ->when($session->exists, fn (Builder $query) => $query->whereKeyNot($session->id))
            ->tap(new OverlappingSessionTime($session->starts_at, $session->ends_at))->exists();

        if ($overlapsStored || $this->overlapsPendingSlot($session)) {
            throw ValidationException::withMessages(['start_time' => trans('sessions.overlap')]);
        }
    }

    private function overlapsPendingSlot(AppointmentSession $session): bool
    {
        $requested = new OccupiedTimes([[$session->starts_at->getTimestamp(), $session->ends_at->getTimestamp()]]);
        $slots = [];
        foreach ($this->issuableSchedules($session->doctor_id) as $schedule) {
            foreach (PracticeScheduleSlots::between($schedule, $session->starts_at, $session->ends_at) as $slot) {
                if ($slot->overlaps($requested)) {
                    $slots[] = $slot;
                }
            }
        }

        return $slots !== [] && $this->pendingSlots($slots, $this->storedSessions($session->doctor_id, $session->exists ? $session->id : null)) !== [];
    }

    /**
     * Slot pertama `$schedule` di antara `$slots` yang bentrok. Sesi terbitan jadwal itu sendiri tidak dihitung; slot yang akan dilewati
     * generator karena bentrok tetap diperiksa, karena justru itu yang ditolak.
     *
     * @param  list<ScheduleSlot>  $slots  urut jam mulai
     * @param  Collection<int, PracticeSchedule>  $issuable
     */
    private function firstClash(PracticeSchedule $schedule, array $slots, Collection $issuable, DoctorStoredSessions $stored): ?ScheduleSlot
    {
        $slots = $this->unissuedFutureSlots($slots, $stored);
        if ($slots === []) {
            return null;
        }

        $others = [];
        foreach ($issuable->except([$schedule->id]) as $other) {
            array_push($others, ...PracticeScheduleSlots::between($other, $slots[0]->startsAt, $slots[count($slots) - 1]->endsAt));
        }
        $occupied = new OccupiedTimes([
            ...$stored->activeIntervals(exceptScheduleId: $schedule->id),
            ...array_map(fn (ScheduleSlot $slot): array => $slot->interval(), $this->pendingSlots($others, $stored)),
        ]);

        foreach ($slots as $slot) {
            if ($slot->overlaps($occupied)) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * Slot yang benar-benar masih akan terbit: belum mulai, belum pernah terbit, dan tidak akan dilewati generator karena sesi tersimpan.
     *
     * @param  list<ScheduleSlot>  $slots
     * @return list<ScheduleSlot>
     */
    private function pendingSlots(array $slots, DoctorStoredSessions $stored): array
    {
        $occupied = new OccupiedTimes($stored->activeIntervals());

        return array_values(array_filter($this->unissuedFutureSlots($slots, $stored), fn (ScheduleSlot $slot): bool => ! $slot->overlaps($occupied)));
    }

    /**
     * @param  list<ScheduleSlot>  $slots
     * @return list<ScheduleSlot>
     */
    private function unissuedFutureSlots(array $slots, DoctorStoredSessions $stored): array
    {
        $now = CarbonImmutable::now('UTC');

        return array_values(array_filter($slots, fn (ScheduleSlot $slot): bool => $slot->startsAt->greaterThan($now) && ! $stored->hasIssued($slot)));
    }

    /** @return Collection<int, PracticeSchedule> */
    private function issuableSchedules(int $doctorId): Collection
    {
        return PracticeSchedule::query()->issuable()->where('doctor_id', $doctorId)->with('branch.scheduleExceptions')->orderBy('id')->get();
    }

    private function storedSessions(int $doctorId, ?int $exceptSessionId = null): DoctorStoredSessions
    {
        return new DoctorStoredSessions($doctorId, CarbonImmutable::now('UTC'), $exceptSessionId);
    }
}
