import type {
    CalendarAppointment,
    CalendarColumn,
    CalendarPendingAppointment,
    CalendarSession,
    CalendarSessionBox,
    MoveIntent,
} from '@/types/assistant-calendar';

/** Pita tujuan drag: sesi pada kolom tertentu (sesi lintas tengah malam bisa tampil di dua kolom Week). */
export type DragTarget = { columnKey: string; session: CalendarSession };

/** Keadaan drag yang dipegang kalender (domains/08-assistant-calendar/ui-calendar-grid.md §3.6). */
export type DragState = {
    appointment: CalendarAppointment;
    source: DragTarget;
    /** Pita di bawah pointer/keyboard (sah atau terlarang); null = di luar pita. */
    over: DragTarget | null;
    /** Posisi baru di antrean sesi asal (indeks 0 di daftar berantrean tanpa kotak yang diambil). */
    position: number;
    /** Drag dimulai dengan keyboard (Spasi). */
    keyboard: boolean;
};

export const targetKey = (target: DragTarget): string =>
    `${target.columnKey}:${target.session.id}`;

/** Kotak berantrean urut `sort_order` lalu `id` (D-317 (i)). */
export function sortedAppointments(
    appointments: CalendarAppointment[],
): CalendarAppointment[] {
    return [...appointments].sort(
        (a, b) => a.sort_order - b.sort_order || a.id - b.id,
    );
}

/** Kotak menunggu urut `submitted_at` lalu `id` (D-315, D-313 (ii)). */
export function sortedPending(
    pending: CalendarPendingAppointment[],
): CalendarPendingAppointment[] {
    return [...pending].sort(
        (a, b) => a.submitted_at.localeCompare(b.submitted_at) || a.id - b.id,
    );
}

/** Semua kotak pita dalam urutan tampil: berantrean lalu menunggu. */
export function sessionBoxes(session: CalendarSession): CalendarSessionBox[] {
    return [
        ...sortedAppointments(session.appointments),
        ...sortedPending(session.pending_appointments),
    ];
}

/**
 * Sesi kosong (D-328): tanpa satu kotak pun (janji temu tampil + pending). Tidak digambar saat diam; saat drag muncul samar
 * bila tujuan sah. Sesi yang hanya berisi pending atau pasien berstatus akhir bukan sesi kosong.
 */
export function isEmptySession(session: CalendarSession): boolean {
    return sessionBoxes(session).length === 0;
}

/** Sesi kolom urut jam mulai lalu `id` (urutan tampil dan urutan berhenti keyboard). */
export function sortedSessions(column: CalendarColumn): CalendarSession[] {
    return [...column.sessions].sort(
        (a, b) => a.start_minute - b.start_minute || a.id - b.id,
    );
}

/** Pita sesi asal (sesi `id` sama): urut ulang sah bila kotak dan sesi boleh diurutkan. */
export function isSameSession(state: DragState, target: DragTarget): boolean {
    return target.session.id === state.source.session.id;
}

/**
 * Tujuan sah (domains/08-assistant-calendar/ui-calendar-grid.md §3.6, D-316 (3)/(4)): sesi sama = `can_reorder` kotak dan sesi; sesi lain = `can_reschedule` kotak
 * dan `move_target.available` sesi tujuan.
 */
export function isValidTarget(state: DragState, target: DragTarget): boolean {
    if (isSameSession(state, target)) {
        return state.appointment.can_reorder && target.session.can_reorder;
    }

    return (
        state.appointment.can_reschedule && target.session.move_target.available
    );
}

/** Kotak berantrean sesi asal tanpa kotak yang diambil. */
export function othersInSource(state: DragState): CalendarAppointment[] {
    return sortedAppointments(state.source.session.appointments).filter(
        (appointment) => appointment.id !== state.appointment.id,
    );
}

/** Posisi awal kotak yang diambil di antrean sesinya. */
export function initialPosition(
    session: CalendarSession,
    appointmentId: number,
): number {
    return sortedAppointments(session.appointments).findIndex(
        (appointment) => appointment.id === appointmentId,
    );
}

/**
 * Niat pindah saat dilepas; null bila tujuan terlarang/di luar pita atau urutan tidak berubah. Urut ulang mengirim urutan
 * baru **lengkap** id `can_reorder` sesi itu (domains/08-assistant-calendar/backend.md §1); pindah sesi = akhir antrean sesi tujuan.
 */
export function dropIntent(state: DragState): MoveIntent | null {
    const { over } = state;

    if (over === null || !isValidTarget(state, over)) {
        return null;
    }

    if (!isSameSession(state, over)) {
        return { kind: 'reschedule', target_session_id: over.session.id };
    }

    if (
        state.position ===
        initialPosition(state.source.session, state.appointment.id)
    ) {
        return null;
    }

    const others = othersInSource(state);
    const ordered = [
        ...others.slice(0, state.position),
        state.appointment,
        ...others.slice(state.position),
    ];

    return {
        kind: 'reorder',
        session_id: state.source.session.id,
        ordered_appointment_ids: ordered
            .filter((appointment) => appointment.can_reorder)
            .map((appointment) => appointment.id),
    };
}

/**
 * Berhenti keyboard kiri/kanan (domains/08-assistant-calendar/ui-calendar-grid.md §3.6, design/06-accessibility.md §Kalender asisten): pita sesi asal dan pita tujuan sah saja, urut kolom lalu jam
 * mulai; terlarang dilewati.
 */
export function keyboardStops(
    columns: CalendarColumn[],
    state: DragState,
): DragTarget[] {
    return columns.flatMap((column) =>
        sortedSessions(column)
            .map((session) => ({ columnKey: column.key, session }))
            .filter(
                (target) =>
                    targetKey(target) === targetKey(state.source) ||
                    (!isSameSession(state, target) &&
                        isValidTarget(state, target)),
            ),
    );
}

/**
 * Keadaan berikut setelah panah (keputusan orchestrator turunan, R2a T10): atas/bawah = posisi di sesi asal (bila boleh
 * diurutkan; maks. posisi terakhir yang tampil), kiri/kanan = pita berhenti sebelumnya/berikutnya. Null = tidak berubah.
 */
export function nextKeyboardState(
    state: DragState,
    code: string,
    columns: CalendarColumn[],
    visibleQueued: number,
): DragState | null {
    const current = state.over ?? state.source;

    if (code === 'ArrowUp' || code === 'ArrowDown') {
        if (!isSameSession(state, current) || !isValidTarget(state, current)) {
            return null;
        }

        const step = code === 'ArrowDown' ? 1 : -1;
        const position = Math.min(
            Math.max(state.position + step, 0),
            Math.max(visibleQueued - 1, 0),
        );

        return position === state.position ? null : { ...state, position };
    }

    if (code === 'ArrowLeft' || code === 'ArrowRight') {
        const stops = keyboardStops(columns, state);
        const index = stops.findIndex(
            (stop) => targetKey(stop) === targetKey(current),
        );
        const next = stops[index + (code === 'ArrowRight' ? 1 : -1)];

        if (next === undefined) {
            return null;
        }

        return {
            ...state,
            over: next,
            position: isSameSession(state, next)
                ? initialPosition(state.source.session, state.appointment.id)
                : state.position,
        };
    }

    return null;
}

/** Cadangan durasi `dropAnimation` bila token tidak terbaca (mis. jsdom): sama token `--motion-drop-duration` (design/02-design-tokens-ukuran.md §7.5). */
const DROP_DURATION_FALLBACK_MS = 200;

/** Durasi kotak kembali ke asal (ms) dari token `--motion-drop-duration`; 0 bila pengguna meminta kurangi gerak. */
export function dropDurationMs(): number {
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
        return 0;
    }

    const value = getComputedStyle(document.documentElement)
        .getPropertyValue('--motion-drop-duration')
        .trim();
    const match = /^(\d+(?:\.\d+)?)(ms|s)$/.exec(value);

    if (match === null) {
        return DROP_DURATION_FALLBACK_MS;
    }

    return Number(match[1]) * (match[2] === 's' ? 1000 : 1);
}

/** Kurva `--motion-panel-ease`; undefined = bawaan `@dnd-kit` bila token tidak terbaca. */
export function dropEasing(): string | undefined {
    const value = getComputedStyle(document.documentElement)
        .getPropertyValue('--motion-panel-ease')
        .trim();

    return value === '' ? undefined : value;
}
