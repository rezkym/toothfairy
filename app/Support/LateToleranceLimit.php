<?php

namespace App\Support;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\PracticeSchedule;

/**
 * Batas toleransi pasien terlambat satu dokter [D-648; domains/03-schedule-sessions/spec.md §4 "Toleransi pasien terlambat"]: menit
 * terpanjang di antara jadwal mingguan aktif dan sesi bukan Dibatalkan dokter itu di semua cabang; null bila keduanya tidak ada.
 * Satu sumber untuk simpan di server dan props halaman.
 */
class LateToleranceLimit
{
    public function forDoctor(int $doctorId): ?int
    {
        return $this->forDoctors([$doctorId])[$doctorId];
    }

    /**
     * Dua query terkelompok untuk seluruh daftar dokter, bukan satu per dokter.
     *
     * @param  array<int, int>  $doctorIds
     * @return array<int, int|null> id dokter => batas menit
     */
    public function forDoctors(array $doctorIds): array
    {
        $schedules = PracticeSchedule::query()->whereIn('doctor_id', $doctorIds)->where('is_active', true)
            ->selectRaw('doctor_id, MAX(TIME_TO_SEC(TIMEDIFF(end_time, start_time))) DIV 60 as minutes')
            ->groupBy('doctor_id')->pluck('minutes', 'doctor_id');
        $sessions = AppointmentSession::query()->whereIn('doctor_id', $doctorIds)->where('state', '!=', SessionState::Cancelled)
            ->selectRaw('doctor_id, MAX(TIMESTAMPDIFF(MINUTE, starts_at, ends_at)) as minutes')
            ->groupBy('doctor_id')->pluck('minutes', 'doctor_id');

        $limits = [];
        foreach ($doctorIds as $doctorId) {
            $longest = max((int) $schedules->get($doctorId, 0), (int) $sessions->get($doctorId, 0));
            $limits[$doctorId] = $longest > 0 ? $longest : null;
        }

        return $limits;
    }
}
