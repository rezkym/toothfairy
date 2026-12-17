<?php

namespace App\Enums;

/** Alasan jadwal mundur yang dipilih pemasang (domains/03-schedule-sessions/spec.md §Jadwal mundur, §6). */
enum SessionDelayReason: string
{
    case DoctorLate = 'doctor_late';
    case PreviousPatientLong = 'previous_patient_long';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::DoctorLate => 'Dokter terlambat datang',
            self::PreviousPatientLong => 'Pasien sebelumnya lama',
            self::Other => 'Lainnya',
        };
    }
}
