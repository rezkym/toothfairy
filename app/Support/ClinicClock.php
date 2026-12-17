<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class ClinicClock
{
    public static function toBranchTimezone(CarbonImmutable $utc, string $timezone): CarbonImmutable
    {
        return $utc->setTimezone($timezone);
    }

    public static function toUtc(CarbonImmutable $local): CarbonImmutable
    {
        return $local->setTimezone('UTC');
    }

    public static function isSessionRunning(CarbonImmutable $startsAt, CarbonImmutable $endsAt): bool
    {
        $now = now('UTC');

        return $now->greaterThanOrEqualTo(self::toUtc($startsAt))
            && $now->lessThan(self::toUtc($endsAt));
    }

    public static function isSessionFinished(CarbonImmutable $endsAt): bool
    {
        return now('UTC')->greaterThanOrEqualTo(self::toUtc($endsAt));
    }

    /**
     * Batas terlambat [domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43), DL-16, D-150, D-521, D-780]:
     * max(starts_at, approved_at) + menit jadwal mundur + toleransi dokter; dihitung, tidak disimpan. Hasil UTC. Pemanggil yang menentukan
     * apakah jadwal mundur aktif; fungsi ini hanya menjumlahkan menit yang diberikan (0 = tanpa jadwal mundur).
     */
    public static function lateDeadline(CarbonImmutable $startsAt, ?CarbonImmutable $approvedAt, int $lateAfterMinutes, int $delayMinutes = 0): CarbonImmutable
    {
        $start = $approvedAt !== null && $approvedAt->greaterThan($startsAt) ? $approvedAt : $startsAt;

        return self::toUtc($start)->addMinutes($delayMinutes + $lateAfterMinutes);
    }

    /** Tanggal mulai sesi di zona cabang untuk teks petugas, mis. "Senin, 10 November 2036" (design/05-ux-writing.md §15). */
    public static function sessionDate(CarbonImmutable $startsAt, string $timezone): string
    {
        return self::toBranchTimezone($startsAt, $timezone)->translatedFormat('l, j F Y');
    }

    /** Jam sesi di zona cabang untuk teks petugas, mis. "08.00–12.00 WIB". */
    public static function sessionTimeRange(CarbonImmutable $startsAt, CarbonImmutable $endsAt, string $timezone): string
    {
        $start = self::toBranchTimezone($startsAt, $timezone);
        $end = self::toBranchTimezone($endsAt, $timezone);

        return $start->format('H.i').'–'.$end->format('H.i').' '.$end->format('T');
    }
}
