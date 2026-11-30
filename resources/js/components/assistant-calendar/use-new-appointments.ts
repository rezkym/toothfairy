import { useEffect, useState } from 'react';
import type { AssistantCalendar } from '@/types/assistant-calendar';

/** Lama sorot "Baru" setelah pendaftaran muncul di kalender. */
const HIGHLIGHT_MS = 30_000;

type Tracker = {
    resetKey: string;
    seen: ReadonlySet<number>;
    fresh: ReadonlySet<number>;
};

function appointmentIds(calendar: AssistantCalendar): number[] {
    return calendar.columns.flatMap((column) =>
        column.sessions.flatMap((session) =>
            session.appointments.map((appointment) => appointment.id),
        ),
    );
}

/**
 * Pendaftaran yang baru muncul setelah render pertama (mis. walk-in sesaat lalu, atau dari polling) untuk disorot "Baru"
 * (D-312 U5). `resetKey` (tanggal, tampilan, dokter) mengganti rentang: rentang baru tidak dianggap baru. Sorot hilang
 * sendiri setelah 30 detik.
 */
export function useNewAppointments(
    calendar: AssistantCalendar,
    resetKey: string,
): ReadonlySet<number> {
    const [tracker, setTracker] = useState<Tracker>(() => ({
        resetKey,
        seen: new Set(appointmentIds(calendar)),
        fresh: new Set(),
    }));
    const ids = appointmentIds(calendar);
    const added = ids.filter((id) => !tracker.seen.has(id));

    // Penyesuaian state saat render (pola React): hanya bila rentang berganti atau ada pendaftaran baru.
    if (tracker.resetKey !== resetKey) {
        setTracker({ resetKey, seen: new Set(ids), fresh: new Set() });
    } else if (added.length > 0) {
        setTracker({
            resetKey,
            seen: new Set([...tracker.seen, ...added]),
            fresh: new Set([...tracker.fresh, ...added]),
        });
    }

    const hasFresh = tracker.fresh.size > 0;

    useEffect(() => {
        if (!hasFresh) {
            return;
        }

        const timer = setTimeout(
            () => setTracker((current) => ({ ...current, fresh: new Set() })),
            HIGHLIGHT_MS,
        );

        return () => clearTimeout(timer);
    }, [hasFresh, tracker.fresh]);

    return tracker.fresh;
}
