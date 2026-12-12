import type {
    AssistantCalendar,
    CalendarPanelEntry,
    CalendarSession,
    CalendarSessionListEntry,
} from '@/types/assistant-calendar';

/** Lingkup tutup: panel teratas (Esc, `>`) atau seluruh tumpukan ("×", overlay). */
export type CloseScope = 'top' | 'all';

export function appointmentIdOf(stack: CalendarPanelEntry[]): number | null {
    for (const entry of stack) {
        // `walk-in` dan `session-list` tidak membawa pendaftaran (session-list paling bawah, detail di atasnya; D-313).
        if ('appointment_id' in entry) {
            return entry.appointment_id;
        }
    }

    return null;
}

/** Sesi entri `session-list` dari props kalender terbaru (domains/08-assistant-calendar/ui-panels.md §3.9); null bila tidak lagi tampil. */
export function sessionOf(
    calendar: AssistantCalendar | undefined,
    entry: CalendarSessionListEntry,
): CalendarSession | null {
    return (
        calendar?.columns
            .find((column) => column.key === entry.column_key)
            ?.sessions.find((session) => session.id === entry.session_id) ??
        null
    );
}

/** Klik di atas intip panel lama tidak menutup apa pun (domains/08-assistant-calendar/ui.md §3.8: intip tidak interaktif). */
export function isOnLowerPanel(event: Event): boolean {
    const pointer = (event as CustomEvent<{ originalEvent: PointerEvent }>)
        .detail.originalEvent;
    const target = pointer.target as Element | null;

    if (target?.closest?.('[data-sonner-toaster]')) {
        return true;
    }

    return Array.from(
        document.querySelectorAll('[data-test^="calendar-panel-"][inert]'),
    ).some((element) => {
        const rect = element.getBoundingClientRect();

        return (
            rect.width > 0 &&
            pointer.clientX >= rect.left &&
            pointer.clientX <= rect.right &&
            pointer.clientY >= rect.top &&
            pointer.clientY <= rect.bottom
        );
    });
}
