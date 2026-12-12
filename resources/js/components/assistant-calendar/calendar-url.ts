import { dashboard } from '@/routes/staff';
import { addCalendarDays } from '@/lib/format-date';
import type { CalendarFilters, CalendarView } from '@/types/assistant-calendar';

const DAYS_PER_WEEK = 7;

type CalendarUrlContext = {
    /** `calendar.today`: hari ini di zona sumbu (bawaan `date` di server). */
    today: string;
    /** Dokter pertama di `calendarDoctors`: bawaan server untuk `view=week` tanpa `doctor_id` (domains/08-assistant-calendar/backend.md §2). */
    firstDoctorId: number | null;
};

/**
 * URL `staff.dashboard` untuk filter kalender setelah `changes`. Nilai bawaan tidak ditulis ke URL (D-286 (1), D-301):
 * `date` = hari ini, `view` = day, dan `doctor_id` kosong (Hari) atau dokter pertama (Minggu).
 */
export function calendarUrl(
    current: CalendarFilters,
    changes: Partial<CalendarFilters>,
    context: CalendarUrlContext,
): string {
    const next = { ...current, ...changes };
    const isDefaultDoctor =
        next.doctor_id === null ||
        (next.view === 'week' && next.doctor_id === context.firstDoctorId);

    return dashboard({
        query: {
            ...(next.date !== context.today && { date: next.date }),
            ...(next.view !== 'day' && { view: next.view }),
            ...(!isDefaultDoctor && { doctor_id: next.doctor_id }),
        },
    }).url;
}

/** Tanggal setelah menekan panah: satu hari (Hari) atau satu pekan (Minggu). */
export function shiftDate(
    date: string,
    view: CalendarView,
    direction: -1 | 1,
): string {
    return addCalendarDays(
        date,
        direction * (view === 'week' ? DAYS_PER_WEEK : 1),
    );
}
