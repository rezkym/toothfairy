import {
    formatCalendarRange,
    formatLongCalendarDate,
    formatShortDate,
    formatWeekdayShort,
} from '@/lib/format-date';
import type {
    AssistantCalendar,
    CalendarFilters,
} from '@/types/assistant-calendar';

/** Judul tanggal ponsel (V5b N3, OQ-74): "Rab, 2 Des 2026" (Hari) atau rentang ringkas (Week); lengkap di aria-label. */
export function shortDateTitle(
    calendar: AssistantCalendar,
    filters: CalendarFilters,
): string {
    if (filters.view === 'week') {
        return dateTitle(calendar, filters);
    }

    return `${formatWeekdayShort(filters.date)}, ${formatShortDate(filters.date)}`;
}

/** Judul tanggal: lengkap (Hari) atau rentang kolom (Week), domains/08-assistant-calendar/ui.md §2.2. */
export function dateTitle(
    calendar: AssistantCalendar,
    filters: CalendarFilters,
): string {
    const first = calendar.columns[0]?.date;
    const last = calendar.columns[calendar.columns.length - 1]?.date;

    if (filters.view === 'week' && first !== undefined && last !== undefined) {
        return formatCalendarRange(first, last);
    }

    return formatLongCalendarDate(filters.date);
}
