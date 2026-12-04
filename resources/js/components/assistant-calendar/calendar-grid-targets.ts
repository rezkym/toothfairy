import {
    isSameSession,
    isValidTarget,
    othersInSource,
} from '@/components/assistant-calendar/calendar-drag';
import type {
    DragState,
    DragTarget,
} from '@/components/assistant-calendar/calendar-drag';
import type { InsertMark } from '@/components/assistant-calendar/session-block';

/** Garis sisip di pita asal: sebelum kotak pada posisi baru, atau sesudah kotak tampil terakhir. */
export function insertMarkFor(
    drag: DragState | null,
    visible: number[],
): InsertMark | null {
    if (
        drag === null ||
        drag.over === null ||
        !isSameSession(drag, drag.over) ||
        !isValidTarget(drag, drag.over)
    ) {
        return null;
    }

    const others = othersInSource(drag)
        .map((appointment) => appointment.id)
        .filter((id) => visible.includes(id));
    const before = others[drag.position];

    if (before !== undefined) {
        return { id: before, edge: 'before' };
    }

    const last = others[others.length - 1];

    return last === undefined ? null : { id: last, edge: 'after' };
}

/**
 * Pita tujuan yang dilepas di sesi kosong: tetap tampil samar selama dialog Pindahkan untuk pendaftaran itu terbuka, dan
 * setelah pindah sesi sukses (`settled`) sampai kalender baru tiba, agar pita tidak berkedip (D-329).
 */
export type HeldTarget = {
    appointmentId: number;
    sessionId: number;
    settled: boolean;
};

/**
 * Sesi kosong yang digambar (D-328): saat drag hanya tujuan sah (pita samar), dan tujuan yang baru dilepas selama dialog
 * Pindahkan pendaftaran itu terbuka. Sesi kosong lain tidak digambar.
 */
export function showsEmptySession(
    drag: DragState | null,
    target: DragTarget,
    held: HeldTarget | null,
    movingAppointmentId: number | null,
): boolean {
    if (drag !== null) {
        return isValidTarget(drag, target);
    }

    return (
        held !== null &&
        (held.settled || held.appointmentId === movingAppointmentId) &&
        held.sessionId === target.session.id
    );
}

export function isDropTarget(
    drag: DragState | null,
    target: DragTarget,
): boolean {
    return (
        drag !== null &&
        drag.over !== null &&
        drag.over.columnKey === target.columnKey &&
        drag.over.session.id === target.session.id &&
        !isSameSession(drag, target) &&
        isValidTarget(drag, target)
    );
}
