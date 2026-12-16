<?php

namespace App\Support;

use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use Carbon\CarbonImmutable;

/**
 * Satu-satunya tempat jadwal mingguan dipecah menjadi slot; dipakai generator dan pemeriksa bentrok (domains/03-schedule-sessions/spec.md
 * §4). Relasi `branch.scheduleExceptions` harus sudah dimuat; syarat praktik aktif ada di `PracticeSchedule::scopeIssuable`.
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
        );
    }

    private static function today(PracticeSchedule $schedule): CarbonImmutable
    {
        return ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $schedule->branch->timezone)->startOfDay();
    }

    private static function lastDate(CarbonImmutable $today): CarbonImmutable
    {
        return $today->addMonthsNoOverflow((int) config('clinic.booking_horizon_months'));
    }

    /** @return list<ScheduleSlot> */
    private static function onDates(PracticeSchedule $schedule, CarbonImmutable $firstDate, CarbonImmutable $lastDate): array
    {
        $exceptionDates = $schedule->branch->scheduleExceptions->where('doctor_id', $schedule->doctor_id)
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();
        $now = CarbonImmutable::now('UTC');
        $slots = [];
        for ($date = $firstDate; $date->lessThanOrEqualTo($lastDate); $date = $date->addDay()) {
            if ($date->dayOfWeekIso === $schedule->day_of_week && ! in_array($date->toDateString(), $exceptionDates, true)) {
                array_push($slots, ...self::onDate($schedule, $date));
            }
        }

        return array_values(array_filter($slots, fn (ScheduleSlot $slot): bool => $slot->startsAt->greaterThan($now)));
    }

    /** @return list<ScheduleSlot> */
    private static function onDate(PracticeSchedule $schedule, CarbonImmutable $date): array
    {
        $blockEnd = $date->setTimeFromTimeString($schedule->end_time);
        $slots = [];
        for ($start = $date->setTimeFromTimeString($schedule->start_time); ; $start = $end) {
            $end = $start->addMinutes($schedule->session_duration_minutes);
            if ($end->greaterThan($blockEnd)) {
                return $slots;
            }

            $slots[] = new ScheduleSlot($schedule->id, ClinicClock::toUtc($start), ClinicClock::toUtc($end));
        }
    }
}
