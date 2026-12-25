import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import {
    isEmptySession,
    sessionBoxes,
    sortedSessions,
} from '@/components/assistant-calendar/calendar-drag';
import {
    assignLanes,
    boxNeeds,
    fitSessionBoxes,
    sessionHeightPx,
} from '@/components/assistant-calendar/calendar-geometry';
import type { SessionWidth } from '@/components/assistant-calendar/calendar-geometry';
import { MAX_LANES } from '@/components/assistant-calendar/session-block';
import {
    sessionDelay,
    sessionPastHours,
    sideLabelText,
} from '@/components/assistant-calendar/session-block-view';
import { spacingPx } from '@/components/assistant-calendar/spacing-px';
import type {
    CalendarColumn,
    CalendarSession,
    CalendarView,
} from '@/types/assistant-calendar';

// Lebar minimum kolom: Hari `min-w-64`, Minggu `min-w-36` (BR2 F3: 7 kolom + sumbu muat di bingkai 1440).
const MIN_COLUMN_PX = { day: spacingPx(64), week: spacingPx(36) } as const;
const TINY_BOX_PX = spacingPx(30);

/**
 * Varian kotak menurut lebar lajur (domains/08-assistant-calendar/ui-calendar-grid.md §3.4 "Sempit"): lebar minimum kolom (`min-w-64` Hari, `min-w-36` Week) ÷
 * banyak lajur; < 120px = nomor + inisial. Tafsiran deterministik (tanpa container query), disetujui orchestrator.
 */
export function boxVariant(view: CalendarView, lanes: number): BoxVariant {
    if (MIN_COLUMN_PX[view] / lanes < TINY_BOX_PX) {
        return 'tiny';
    }

    return view === 'week' || lanes > 1 ? 'narrow' : 'full';
}

/**
 * Konteks aturan muat yang sama untuk grid (roving tabindex, drag, "+N") dan `SessionBlock` (D-375): perangkat, tampilan,
 * lebar kolom terukur (null sebelum diukur), dan zona sumbu (teks label kiri).
 */
export type FitContext = {
    phone: boolean;
    view: CalendarView;
    columnPx: number | null;
    axisTimezone: string;
};

/** Banyak lajur sesi SAAT DIAM: dari sesi yang tampil saat diam (D-329), bukan pita samar drag. */
function restLanes(column: CalendarColumn, session: CalendarSession): number {
    const entry = assignLanes(
        column.sessions.filter((candidate) => !isEmptySession(candidate)),
    ).find((candidate) => candidate.session.id === session.id);

    return Math.min(entry?.lanes ?? 1, MAX_LANES);
}

/**
 * Masukan aturan muat satu sesi SAAT DIAM (D-372, D-375): kolom sempit (Week, atau Hari dengan sesi tampil lain yang
 * beririsan) dan lebar lajur (kolom ÷ lajur). Dihitung dari keadaan diam agar kotak tidak hilang/muncul saat drag menambah
 * pita samar.
 */
export function sessionFitLayout(
    context: FitContext,
    column: CalendarColumn,
    session: CalendarSession,
): { narrow: boolean; width: SessionWidth | null } {
    const lanes = restLanes(column, session);

    return {
        narrow: context.view === 'week' || lanes > 1,
        width:
            context.columnPx === null
                ? null
                : {
                      lanePx: context.columnPx / lanes,
                      sideLabel: sideLabelText(session, context.axisTimezone),
                      // Sama dengan `compact` tombol teks di `SessionBlock` (R4 no. 12, D-373).
                      compact:
                          boxVariant(context.view, lanes) !== 'full' ||
                          context.phone,
                      showStatus: boxVariant(context.view, lanes) === 'full',
                      boxes: sessionBoxes(session).map(boxNeeds),
                      pending: session.pending_appointments.length,
                  },
    };
}

/** Kotak yang tampil di pita menurut aturan muat (urutan tampil), dipakai roving tabindex dan drag. */
export function visibleBoxIds(
    session: CalendarSession,
    context: FitContext,
    column: CalendarColumn,
): number[] {
    const boxes = sessionBoxes(session);
    const layout = sessionFitLayout(context, column, session);
    const fit = fitSessionBoxes(
        sessionHeightPx(session.end_minute - session.start_minute),
        boxes.length,
        session.walk_in.available,
        context.phone,
        layout.narrow,
        layout.width,
        sessionDelay(session, context.axisTimezone),
        sessionPastHours(session, context.axisTimezone),
    );

    return boxes.slice(0, fit.visibleCount).map((box) => box.id);
}

export type HiddenBox = {
    key: string;
    session: CalendarSession;
    patientName: string;
    hiddenCount: number;
};

/** Kotak yang ada di sesi tetapi tersembunyi di chip "+N" (OQ-73); null bila tidak ditemukan atau tampak. */
export function findHiddenBox(
    columns: CalendarColumn[],
    appointmentId: number,
    context: FitContext,
): HiddenBox | null {
    for (const column of columns) {
        for (const session of column.sessions) {
            const boxes = sessionBoxes(session);
            const box = boxes.find(
                (candidate) => candidate.id === appointmentId,
            );
            const visible = visibleBoxIds(session, context, column);

            if (box !== undefined && !visible.includes(box.id)) {
                return {
                    key: `${column.key}:${session.id}`,
                    session,
                    patientName: box.patient_name,
                    hiddenCount: boxes.length - visible.length,
                };
            }
        }
    }

    return null;
}

/** Kunci kotak unik per kolom: sesi lintas tengah malam di Week memuat pendaftaran yang sama di dua kolom. */
export function cardKeys(
    column: CalendarColumn,
    context: FitContext,
): string[] {
    return sortedSessions(column).flatMap((session) =>
        visibleBoxIds(session, context, column).map(
            (id) => `${column.key}:${id}`,
        ),
    );
}

/** Lebar minimum kolom (design/02-design-tokens-ukuran.md §7.4); ponsel Hari = satu dokter selebar bingkai (domains/08-assistant-calendar/ui.md §6.2, D-319 (7)). */
export function columnWidthClass(view: CalendarView, phone: boolean): string {
    if (view === 'week') {
        return 'min-w-36';
    }

    return phone ? 'min-w-0' : 'min-w-64';
}
