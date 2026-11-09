import { formatLongDate } from '@/lib/format-date';

/** Bentuk PracticeScheduleResource (03-system-design §2.2, D-90); jam `HH:mm` lokal cabang. */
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

/** Bentuk ScheduleDoctorResource + ScheduleBranchResource (D-90): pilihan dokter/cabang berscope. */
export type ScheduleDoctor = {
    id: number;
    display_name: string;
    branches: { id: number; name: string; timezone: string }[];
};

export type ScheduleTab = 'routine' | 'exceptions';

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
 * Tab aktif dari query `?tab=` (design/03 §7, D-91). Bawaan dan nilai tak dikenal = `routine`;
 * `late-tolerance` baru dikenali setelah MT-T2.6-02 membuat isinya.
 */
export function scheduleTab(url: string): ScheduleTab {
    const tab = new URL(url, 'http://localhost').searchParams.get('tab');

    return tab === 'exceptions' ? 'exceptions' : 'routine';
}

/** Urut tampil hari → jam mulai → id (D-91), tanpa mengubah props. */
export function sortSchedules(items: PracticeSchedule[]): PracticeSchedule[] {
    return [...items].sort(
        (a, b) =>
            a.day_of_week - b.day_of_week ||
            a.start_time.localeCompare(b.start_time) ||
            a.id - b.id,
    );
}

/** Urut tanggal naik lalu id (D-91), tanpa mengubah props. */
export function sortExceptions(
    items: ScheduleException[],
): ScheduleException[] {
    return [...items].sort(
        (a, b) => a.date.localeCompare(b.date) || a.id - b.id,
    );
}

/**
 * Tanggal lengkap (design/07 §3) untuk tanggal kalender `Y-m-d` yang sudah lokal cabang:
 * dibaca sebagai tengah malam UTC dan diformat di UTC agar hari tidak bergeser.
 */
export function formatExceptionDate(date: string): string {
    return formatLongDate(`${date}T00:00:00Z`, 'UTC');
}
