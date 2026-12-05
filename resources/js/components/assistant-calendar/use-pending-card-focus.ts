import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { findHiddenBox } from '@/components/assistant-calendar/calendar-grid-fit';
import { hiddenResultText } from '@/components/assistant-calendar/calendar-text';
import { formatSessionTime } from '@/components/sessions/session-options';
import type {
    AssistantCalendar,
    CalendarView,
} from '@/types/assistant-calendar';

type PendingCardFocusOptions = {
    /** Pendaftaran yang kotaknya harus difokus begitu muncul (hasil walk-in/pindah, N2); null = tidak ada. */
    pendingFocusId: number | null;
    calendar: AssistantCalendar;
    phone: boolean;
    view: CalendarView;
    columnPx: number | null;
    cardRefs: RefObject<Map<string, HTMLButtonElement>>;
    /** Kotak (atau chip "+N") sudah ada di DOM: pemanggil memfokuskan atau menjadikannya pemicu. */
    onPendingFocus: (card: HTMLElement) => void;
};

/**
 * Fokus kotak hasil walk-in/pindah begitu muncul (N2). Bila kotak itu tersembunyi di chip "+N" (OQ-73), fokus dipindah ke chip
 * pitanya dan pengumuman `hiddenResult` diisi untuk wilayah `aria-live`.
 */
export function usePendingCardFocus({
    pendingFocusId,
    calendar,
    phone,
    view,
    columnPx,
    cardRefs,
    onPendingFocus,
}: PendingCardFocusOptions) {
    const { columns } = calendar;
    const chipRefs = useRef(new Map<string, HTMLButtonElement>());
    // OQ-73: pengumuman saat kotak hasil tersembunyi di "+N" (fokus dipindah ke chip).
    const [hiddenResult, setHiddenResult] = useState('');

    useEffect(() => {
        if (pendingFocusId === null) {
            return;
        }

        for (const [key, card] of cardRefs.current) {
            if (key.endsWith(`:${pendingFocusId}`)) {
                setHiddenResult('');
                onPendingFocus(card);

                return;
            }
        }

        // OQ-73: kotak hasil tersembunyi di "+N" → fokus ke chip pitanya + pengumuman.
        const hidden = findHiddenBox(columns, pendingFocusId, {
            phone,
            view,
            columnPx,
            axisTimezone: calendar.timezone,
        });
        const chip =
            hidden === null ? undefined : chipRefs.current.get(hidden.key);

        if (hidden !== null && chip !== undefined) {
            setHiddenResult(
                hiddenResultText(
                    hidden.patientName,
                    hidden.hiddenCount,
                    formatSessionTime(hidden.session),
                ),
            );
            onPendingFocus(chip);
        }
    }, [
        pendingFocusId,
        calendar,
        onPendingFocus,
        columns,
        phone,
        view,
        columnPx,
        cardRefs,
    ]);

    function registerChip(key: string) {
        return (element: HTMLButtonElement | null) => {
            if (element === null) {
                chipRefs.current.delete(key);
            } else {
                chipRefs.current.set(key, element);
            }
        };
    }

    return { hiddenResult, registerChip };
}
