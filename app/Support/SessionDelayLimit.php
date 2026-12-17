<?php

namespace App\Support;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\PracticeSchedule;
use Carbon\CarbonImmutable;

/**
 * Batas menit jadwal mundur = jam praktik hari itu (domains/03-schedule-sessions/spec.md §Jam praktik hari itu; D-709, D-710). Sesi hasil
 * jadwal: blok jadwalnya. Sesi manual: mulai sesi pertama sampai selesai sesi terakhir dokter itu (semua cabang, bukan Dibatalkan) pada
 * tanggal lokal cabang sesi ini, dipotong jam buka cabang sesi ini; cabang tutup, belum diatur, atau potongan kosong = lama sesi itu.
 */
class SessionDelayLimit
{
    public function __construct(private readonly BranchOpeningHours $openingHours) {}

    public function forSession(AppointmentSession $session): int
    {
        return $session->practice_schedule_id === null ? $this->manualMinutes($session) : $this->scheduleBlockMinutes($session->practice_schedule_id);
    }

    private function scheduleBlockMinutes(int $scheduleId): int
    {
        $schedule = PracticeSchedule::query()->findOrFail($scheduleId, ['id', 'start_time', 'end_time']);

        return (int) CarbonImmutable::createFromTimeString($schedule->start_time)->diffInMinutes(CarbonImmutable::createFromTimeString($schedule->end_time));
    }

    private function manualMinutes(AppointmentSession $session): int
    {
        $session->loadMissing('branch');
        $timezone = $session->branch->timezone;
        $date = ClinicClock::toBranchTimezone($session->starts_at, $timezone)->toDateString();
        $dayStart = ClinicClock::toUtc(CarbonImmutable::parse($date, $timezone));
        $range = AppointmentSession::query()->where('doctor_id', $session->doctor_id)->where('state', '!=', SessionState::Cancelled)
            ->where('starts_at', '>=', $dayStart)->where('starts_at', '<', $dayStart->addDay())
            ->toBase()->selectRaw('min(starts_at) as first_start, max(ends_at) as last_end')->first();
        $opening = $this->openingHours->forDate($session->branch, $date);
        $ownLength = (int) $session->starts_at->diffInMinutes($session->ends_at);
        if ($range === null || $range->first_start === null || ! $opening->isOpen()) {
            return $ownLength;
        }

        $start = CarbonImmutable::parse($range->first_start, 'UTC')->max($opening->startsAtUtc);
        $end = CarbonImmutable::parse($range->last_end, 'UTC')->min($opening->endsAtUtc);

        return $end->greaterThan($start) ? (int) $start->diffInMinutes($end) : $ownLength;
    }
}
