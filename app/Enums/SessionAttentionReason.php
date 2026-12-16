<?php

namespace App\Enums;

/**
 * Sebab sesi mendatang tidak lagi sesuai (domains/03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan): penanda pada sesi
 * berpasien, dan alasan pada catatan aktivitas sesi kosong yang dibatalkan otomatis.
 */
enum SessionAttentionReason: string
{
    case PatternChanged = 'pattern_changed';
    case ScheduleDeactivated = 'schedule_deactivated';
    case DoctorException = 'doctor_exception';
    case OutsideOpeningHours = 'outside_opening_hours';

    public function label(): string
    {
        return match ($this) {
            self::PatternChanged => 'Jadwal rutin diubah',
            self::ScheduleDeactivated => 'Jadwal rutin dinonaktifkan',
            self::DoctorException => 'Dokter tidak praktik pada tanggal ini',
            self::OutsideOpeningHours => 'Di luar jam buka cabang',
        };
    }
}
