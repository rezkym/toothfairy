<?php

namespace App\Support;

use App\Models\AppointmentSession;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Satu-satunya tempat jadwal mingguan dipecah menjadi slot yang akan terbit; dipakai generator, pemeriksa bentrok, dan peringatan asisten
 * (domains/03-schedule-sessions/spec.md §4). Slot yang tidak berada di dalam jam buka cabang pada tanggal lokalnya tidak akan terbit dan
 * tidak dihitung [D-503]. Relasi `PracticeSchedule::scopeWithSlotData` harus sudah dimuat (jumlah query tidak tumbuh dengan jumlah tanggal);
 * syarat praktik aktif ada di `PracticeSchedule::scopeIssuable`.
 */
class PracticeScheduleSlots
{
    /**
     * Slot yang belum mulai, dari hari ini (tanggal lokal cabang) sampai batas pemesanan, tanpa tanggal pengecualian, urut jam mulai.
     *
     * @return list<ScheduleSlot>
     */
    public static function untilHorizon(PracticeSchedule $schedule): array
    {
        return self::untilHorizonWithSkipped($schedule)[0];
    }

    /**
     * Sama dengan `untilHorizon`, ditambah slot yang dilewati karena berada di luar jam buka cabang (untuk catatan penerbitan).
     *
     * @return array{list<ScheduleSlot>, list<SkippedScheduleSlot>} slot yang akan terbit dan slot yang dilewati, urut jam mulai
     */
    public static function untilHorizonWithSkipped(PracticeSchedule $schedule): array
    {
        $today = self::today($schedule);

        return self::onDates($schedule, $today, self::lastDate($today));
    }

    /**
     * Sama dengan `untilHorizon`, dibatasi tanggal lokal yang memuat `$from` sampai `$until`.
     *
     * @return list<ScheduleSlot>
     */
    public static function between(PracticeSchedule $schedule, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $timezone = $schedule->branch->timezone;
        $today = self::today($schedule);

        return self::onDates(
            $schedule,
            $today->max(ClinicClock::toBranchTimezone($from, $timezone)->startOfDay()),
            self::lastDate($today)->min(ClinicClock::toBranchTimezone($until, $timezone)->startOfDay()),
        )[0];
    }

    /**
     * Slot terbit sesi itu masih dihasilkan pola jadwal sekarang: hari, blok, lama sesi, dan jam buka pada tanggal lokal slotnya, dengan jam
     * mulai dan selesai sama persis. Pengecualian dokter, bentrok, dan "sudah pernah terbit" tidak ikut menentukan [D-681].
     */
    public static function stillHasIssuedSlot(PracticeSchedule $schedule, AppointmentSession $session): bool
    {
        if ($session->issued_starts_at === null || $session->issued_ends_at === null) {
            throw new LogicException('Sesi hasil jadwal tidak menyimpan slot terbitnya.');
        }

        $date = ClinicClock::toBranchTimezone($session->issued_starts_at, $schedule->branch->timezone)->startOfDay();
        if ($date->dayOfWeekIso !== $schedule->day_of_week) {
            return false;
        }

        $issued = [$session->issued_starts_at->getTimestamp(), $session->issued_ends_at->getTimestamp()];
        [$inside] = self::onDate($schedule, $date, app(BranchOpeningHours::class)->forLoadedDate($schedule->branch, $date));

        return in_array($issued, array_map(fn (ScheduleSlot $slot): array => $slot->interval(), $inside), true);
    }

    private static function today(PracticeSchedule $schedule): CarbonImmutable
    {
        return ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $schedule->branch->timezone)->startOfDay();
    }

    private static function lastDate(CarbonImmutable $today): CarbonImmutable
    {
        return $today->addMonthsNoOverflow((int) config('clinic.booking_horizon_months'));
    }

    /** @return array{list<ScheduleSlot>, list<SkippedScheduleSlot>} */
    private static function onDates(PracticeSchedule $schedule, CarbonImmutable $firstDate, CarbonImmutable $lastDate): array
    {
        $exceptionDates = $schedule->branch->scheduleExceptions->where('doctor_id', $schedule->doctor_id)
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();
        $openingHours = app(BranchOpeningHours::class);
        $now = CarbonImmutable::now('UTC');
        $slots = [];
        $skipped = [];
        for ($date = $firstDate; $date->lessThanOrEqualTo($lastDate); $date = $date->addDay()) {
            if ($date->dayOfWeekIso !== $schedule->day_of_week || in_array($date->toDateString(), $exceptionDates, true)) {
                continue;
            }

            [$inside, $outside] = self::onDate($schedule, $date, $openingHours->forLoadedDate($schedule->branch, $date));
            array_push($slots, ...$inside);
            array_push($skipped, ...$outside);
        }

        return [
            array_values(array_filter($slots, fn (ScheduleSlot $slot): bool => $slot->startsAt->greaterThan($now))),
            array_values(array_filter($skipped, fn (SkippedScheduleSlot $skippedSlot): bool => $skippedSlot->slot->startsAt->greaterThan($now))),
        ];
    }

    /** @return array{list<ScheduleSlot>, list<SkippedScheduleSlot>} */
    private static function onDate(PracticeSchedule $schedule, CarbonImmutable $date, BranchOpening $opening): array
    {
        $blockEnd = $date->setTimeFromTimeString($schedule->end_time);
        $inside = [];
        $outside = [];
        for ($start = $date->setTimeFromTimeString($schedule->start_time); ; $start = $end) {
            $end = $start->addMinutes($schedule->session_duration_minutes);
            if ($end->greaterThan($blockEnd)) {
                return [$inside, $outside];
            }

            $slot = new ScheduleSlot($schedule->id, ClinicClock::toUtc($start), ClinicClock::toUtc($end));
            if ($opening->contains($start->format('H:i'), $end->format('H:i'))) {
                $inside[] = $slot;
            } else {
                $outside[] = new SkippedScheduleSlot($slot, $opening->state);
            }
        }
    }
}
