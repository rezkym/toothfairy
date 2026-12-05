import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import {
    formatSessionTime,
    sessionLocalDate,
} from '@/components/sessions/session-options';
import { formatShortDateInZone } from '@/lib/format-date';
import type {
    CalendarAppointment,
    CalendarSession,
    CalendarWalkInAlternative,
    MoveIntent,
} from '@/types/assistant-calendar';

/** Sesi tujuan yang ditampilkan: sesi kalender atau sesi alternatif DL-42 dari 422. */
export type TargetSummary = CalendarSession | CalendarWalkInAlternative;

/** Pilihan di dialog: posisi di sesi yang sama (indeks di antara kotak lain yang bisa diurutkan) atau sesi tujuan. */
export type Choice =
    | { kind: 'reorder'; position: number }
    | { kind: 'reschedule'; sessionId: number }
    | null;

/** Kotak lain di sesi asal yang ikut diurutkan (urut `sort_order` dari props), tanpa kotak yang dipindah. */
export function reorderSiblings(
    session: CalendarSession,
    appointmentId: number,
): CalendarAppointment[] {
    return session.appointments.filter(
        (box) => box.id !== appointmentId && box.can_reorder,
    );
}

/** Posisi kotak saat ini di antara kotak yang bisa diurutkan (urut `sort_order` dari props). */
export function currentPosition(
    session: CalendarSession,
    appointmentId: number,
) {
    return Math.max(
        0,
        session.appointments
            .filter((box) => box.can_reorder)
            .findIndex((box) => box.id === appointmentId),
    );
}

/**
 * Pilihan awal: dari niat drag; dari tombol = kosong, kecuali bila hanya urut ulang yang tersedia (kotak Menunggu,
 * D-316 (3); V5 C5) sehingga dialog langsung berisi posisi.
 */
export function initialChoice(
    intent: MoveIntent | null,
    appointmentId: number,
    onlyReorder: boolean,
    position: number,
): Choice {
    if (intent === null) {
        return onlyReorder ? { kind: 'reorder', position } : null;
    }

    if (intent.kind === 'reschedule') {
        return { kind: 'reschedule', sessionId: intent.target_session_id };
    }

    return {
        kind: 'reorder',
        position: Math.max(
            0,
            intent.ordered_appointment_ids.indexOf(appointmentId),
        ),
    };
}

/** Sesi tujuan unik per `id` (sesi lintas tengah malam muncul dua kali di Week), tanpa sesi asal. */
export function uniqueTargets(
    sessions: CalendarSession[],
    originId: number,
): CalendarSession[] {
    const seen = new Set<number>([originId]);

    return sessions.filter((session) => {
        if (seen.has(session.id)) {
            return false;
        }

        seen.add(session.id);

        return true;
    });
}

export function isSameDay(
    target: TargetSummary,
    origin: CalendarSession,
): boolean {
    return (
        sessionLocalDate(target.starts_at, target.branch_timezone) ===
        sessionLocalDate(origin.starts_at, origin.branch_timezone)
    );
}

/** Sesi alternatif yang dipilih dari 422, atau sesi tujuan dari tampilan. */
export function resolveTarget(
    choice: Choice,
    alternative: CalendarWalkInAlternative | null,
    targets: CalendarSession[],
): TargetSummary | null {
    if (choice?.kind !== 'reschedule') {
        return null;
    }

    if (alternative?.id === choice.sessionId) {
        return alternative;
    }

    return targets.find((item) => item.id === choice.sessionId) ?? null;
}

export function dialogTitle(
    choice: Choice,
    name: string,
    target: TargetSummary | null,
    origin: CalendarSession,
): string {
    if (choice === null) {
        return PANEL_TEXT.move.titleButton(name);
    }

    if (choice.kind === 'reorder') {
        return PANEL_TEXT.move.titleReorder(name);
    }

    return PANEL_TEXT.move.titleReschedule(
        name,
        target === null ? '' : sessionLabel(target, origin),
    );
}

/** "{jam}–{jam} WIB" + ", {tanggal pendek}" bila tanggalnya beda dengan sesi asal. */
export function sessionLabel(
    target: TargetSummary,
    origin: CalendarSession,
): string {
    const time = formatSessionTime(target);

    if (isSameDay(target, origin)) {
        return time;
    }

    return `${time}, ${formatShortDateInZone(target.starts_at, target.branch_timezone)}`;
}
