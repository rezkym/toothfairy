import {
    formatDateTimeWithZone,
    formatLongDate,
    formatTimeRange,
} from '@/lib/format-date';

/** Bentuk PracticeScheduleResource (domains/03-schedule-sessions/backend.md §5, D-90); jam `HH:mm` lokal cabang. */
export type PracticeSchedule = {
    id: number;
    doctor_id: number;
    branch_id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    session_duration_minutes: number;
    default_capacity: number;
    is_active: boolean;
};

/** Bentuk ScheduleExceptionResource (D-90); tanggal `Y-m-d` lokal cabang. */
export type ScheduleException = {
    id: number;
    doctor_id: number;
    branch_id: number;
    date: string;
    reason: string | null;
};

/** Audit toleransi terakhir (D-95); `changed_at` ISO-8601 UTC, `causer_name` null bila akun tak terbaca. */
export type LateToleranceLastChange = {
    causer_name: string | null;
    changed_at: string;
};

/**
 * Bentuk ScheduleDoctorResource + ScheduleBranchResource (D-90, D-95): pilihan dokter/cabang berscope
 * beserta toleransi aktif dan pengubah terakhirnya (satu nilai per dokter, bukan per cabang).
 */
export type ScheduleDoctor = {
    id: number;
    display_name: string;
    branches: { id: number; name: string; timezone: string }[];
    late_after_minutes: number | null;
    late_tolerance_last_change: LateToleranceLastChange | null;
    /** Dokter juga praktik aktif di cabang di luar scope pengguna (D-244 P5); tanpa nama/ID cabang lain (P6). */
    late_tolerance_applies_to_other_branches: boolean;
    /** Batas toleransi (PK-24): menit terpanjang jadwal aktif dan sesi tidak Dibatalkan dokter di semua cabang; null bila belum ada keduanya. */
    late_tolerance_limit_minutes: number | null;
};

export type ScheduleTab = 'routine' | 'exceptions' | 'late-tolerance';

/** Nama hari ISO 1–7 (schema `day_of_week`) dalam bahasa Indonesia (D-91). */
export const DAY_NAMES: Record<number, string> = {
    1: 'Senin',
    2: 'Selasa',
    3: 'Rabu',
    4: 'Kamis',
    5: 'Jumat',
    6: 'Sabtu',
    7: 'Minggu',
};

/**
 * Tab aktif dari query `?tab=` (design/03-layout-navigation-tab.md §7, D-91, D-96). Bawaan dan nilai tak dikenal = `routine`.
 */
export function scheduleTab(url: string): ScheduleTab {
    const tab = new URL(url, 'http://localhost').searchParams.get('tab');

    return tab === 'exceptions' || tab === 'late-tolerance' ? tab : 'routine';
}

/** Teks bantu batas toleransi (PK-24, 03 ui §2); satu sumber untuk panel Toleransi. */
export function maxLateToleranceHelp(minutes: number): string {
    return `Maksimal ${minutes} menit.`;
}

/** Alasan isian toleransi nonaktif: dokter belum punya jadwal aktif maupun sesi (PK-24, D-648); sama dengan pesan penolakan server. */
export const NO_SCHEDULE_FOR_TOLERANCE = 'Buat jadwal praktik dulu';

/** "Toleransi saat ini: {n} menit" / "Belum diatur" (D-94 C5, D-96). */
export function lateToleranceCurrentText(minutes: number | null): string {
    return `Toleransi saat ini: ${minutes === null ? 'Belum diatur' : `${minutes} menit`}`;
}

/**
 * Pengubah terakhir (domains/03-schedule-sessions/spec.md §Toleransi pasien terlambat, D-96): waktu di zona klinik (`clinicTimezone`, D-73) karena toleransi
 * melekat pada dokter, bukan cabang. Nama null → tanpa "oleh {nama}" dan tanpa penjelasan karangan.
 */
export function lateToleranceChangeText(
    change: LateToleranceLastChange,
    timeZone: string,
): string {
    const when = formatDateTimeWithZone(change.changed_at, timeZone);

    return change.causer_name === null
        ? `Terakhir diubah pada ${when}`
        : `Terakhir diubah oleh ${change.causer_name} pada ${when}`;
}

/**
 * Tanggal lengkap (design/05-ux-writing.md §15.1) untuk tanggal kalender `Y-m-d` yang sudah lokal cabang:
 * dibaca sebagai tengah malam UTC dan diformat di UTC agar hari tidak bergeser.
 */
export function formatExceptionDate(date: string): string {
    return formatLongDate(`${date}T00:00:00Z`, 'UTC');
}

/** Kunci query dua daftar halaman `staff/schedules` (D-265); sama dengan nama paginator dan `ScheduleIndexRequest`. Belum ada urut kolom. */
export const SCHEDULE_KEYS = {
    page: 'schedules_page',
    sort: 'schedules_sort',
    direction: 'schedules_direction',
    perPage: 'schedules_per_page',
};
export const EXCEPTION_KEYS = {
    page: 'exceptions_page',
    sort: 'exceptions_sort',
    direction: 'exceptions_direction',
    perPage: 'exceptions_per_page',
};

/** Cabang praktik sebuah jadwal atau pengecualian menurut pilihan dokter berscope; `undefined` bila di luar pilihan. */
export function scheduleBranch(
    item: Pick<PracticeSchedule, 'doctor_id' | 'branch_id'>,
    doctors: ScheduleDoctor[],
): ScheduleDoctor['branches'][number] | undefined {
    return doctors
        .find((doctor) => doctor.id === item.doctor_id)
        ?.branches.find((branch) => branch.id === item.branch_id);
}

/** Jam jadwal "08:00–12:00" dalam zona cabangnya (D-91). */
export function scheduleTimeText(
    schedule: PracticeSchedule,
    doctors: ScheduleDoctor[],
): string {
    return formatTimeRange(
        schedule.start_time,
        schedule.end_time,
        scheduleBranch(schedule, doctors)?.timezone ?? '',
    );
}
