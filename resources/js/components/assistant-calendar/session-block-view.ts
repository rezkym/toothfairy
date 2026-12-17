import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import { sessionBoxes } from '@/components/assistant-calendar/calendar-drag';
import {
    fitSessionBoxes,
    sessionHeightPx,
    sessionShowsStatus,
} from '@/components/assistant-calendar/calendar-geometry';
import type {
    SessionDelay,
    SessionFit,
    SessionPastHours,
    SessionWidth,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    sessionLabel,
    sessionShortLabel,
    sessionStartLabel,
} from '@/components/assistant-calendar/calendar-text';
import type { SessionChipDetail } from '@/components/assistant-calendar/calendar-text';
import {
    formatSessionTime,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { formatPlainTimeRange, zoneAbbreviation } from '@/lib/format-date';
import type {
    CalendarSession,
    CalendarSessionBox,
} from '@/types/assistant-calendar';

type SessionBlockViewInput = {
    emptyTarget: boolean;
    variant: BoxVariant;
    layout: { narrow: boolean; width: SessionWidth | null };
    phone: boolean;
    axisTimezone: string;
    newAppointmentIds: ReadonlySet<number>;
};

export type SessionBlockView = {
    range: string;
    shortRange: string;
    boxes: CalendarSessionBox[];
    fit: SessionFit;
    showStatus: boolean;
    label: string;
    chipIsNew: boolean;
    detail: SessionChipDetail;
    overlay: boolean;
};

/** Teks label kiri "16.00 · 5/5" (zona cabang disebut bila berbeda dari sumbu, D-311 (1)); juga masukan lebar D-375. */
export function sideLabelText(
    session: CalendarSession,
    axisTimezone: string,
): string {
    const startTime = sessionLocalTime(
        session.starts_at,
        session.branch_timezone,
    ).replace(':', '.');
    const start =
        session.branch_timezone === axisTimezone
            ? startTime
            : `${startTime} ${zoneAbbreviation(session.branch_timezone) ?? ''}`.trim();

    return sessionStartLabel(start, session.filled_capacity, session.capacity);
}

/** Rentang jam label kepala: tanpa singkatan zona bila zona cabang sama dengan zona sumbu (sumbu sudah menyebut zona, D-311 (1)). */
export function sessionShortRange(
    session: CalendarSession,
    axisTimezone: string,
): string {
    return session.branch_timezone === axisTimezone
        ? formatPlainTimeRange(
              sessionLocalTime(session.starts_at, session.branch_timezone),
              sessionLocalTime(session.ends_at, session.branch_timezone),
          )
        : formatSessionTime(session);
}

/** Label kepala sesi "rentang · kuota" yang dibawa kedua penanda ke aturan muat. */
function sessionHeadLabel(
    session: CalendarSession,
    axisTimezone: string,
): string {
    return sessionShortLabel(
        sessionShortRange(session, axisTimezone),
        session.filled_capacity,
        session.capacity,
    );
}

/** Masukan penanda jadwal mundur untuk aturan muat (D-717); null bila sesi tanpa jadwal mundur. */
export function sessionDelay(
    session: CalendarSession,
    axisTimezone: string,
): SessionDelay | null {
    return session.delay_minutes === null
        ? null
        : {
              minutes: session.delay_minutes,
              headLabel: sessionHeadLabel(session, axisTimezone),
          };
}

/** Masukan penanda melewati jam praktik untuk aturan muat (D-783); null bila server tidak mengirim angka. */
export function sessionPastHours(
    session: CalendarSession,
    axisTimezone: string,
): SessionPastHours | null {
    return session.past_hours_unserved_count === null
        ? null
        : {
              count: session.past_hours_unserved_count,
              headLabel: sessionHeadLabel(session, axisTimezone),
          };
}

/**
 * Turunan tampilan satu sesi untuk `SessionBlock`: rentang jam, kotak dan aturan muat (D-371), status seragam (D-378 (b)),
 * nama aksesibel sesi, sorotan "Baru" tombol teks (OQ-73), dan "Daftarkan" bertumpuk di label (D-372).
 */
export function sessionBlockView(
    session: CalendarSession,
    {
        emptyTarget,
        variant,
        layout,
        phone,
        axisTimezone,
        newAppointmentIds,
    }: SessionBlockViewInput,
): SessionBlockView {
    const range = formatSessionTime(session);
    const shortRange = sessionShortRange(session, axisTimezone);
    const boxes = sessionBoxes(session);
    // Pita tujuan sesi kosong bukan jalur walk-in (D-328): walk-in ke sesi kosong lewat halaman Walk-in.
    const walkIn = session.walk_in.available && !emptyTarget;
    const fit = fitSessionBoxes(
        sessionHeightPx(session.end_minute - session.start_minute),
        boxes.length,
        walkIn,
        phone,
        layout.narrow,
        layout.width,
        // Sesi kosong yang hanya tujuan drag tanpa pasien: tanpa penanda (D-717, D-783).
        emptyTarget ? null : sessionDelay(session, axisTimezone),
        emptyTarget ? null : sessionPastHours(session, axisTimezone),
    );
    // D-378 (b): teks status/badge seragam per sesi — tampak di semua kotak tampil atau tidak satu pun.
    const showStatus = sessionShowsStatus(
        boxes.slice(0, fit.visibleCount),
        fit.cardPx,
        variant,
    );
    const label = sessionLabel({
        range,
        doctorName: session.doctor_name,
        branchName: session.branch_name,
        stateLabel: session.state_label,
        filled: session.filled_capacity,
        capacity: session.capacity,
        isRunning: session.is_running,
        delayMinutes: session.delay_minutes,
        pastHoursCount: session.past_hours_unserved_count,
        isFull: session.remaining_capacity === 0,
        continuesBefore: session.continues_before,
        continuesAfter: session.continues_after,
        walkInReason: session.walk_in.available ? null : session.walk_in.reason,
    });
    // OQ-73: tombol teks disorot "Baru" bila kotak hasil (walk-in/pindah/urut ulang) tersembunyi di "+N".
    const chipIsNew = boxes
        .slice(fit.visibleCount)
        .some((box) => newAppointmentIds.has(box.id));
    const detail: SessionChipDetail = {
        filled: session.filled_capacity,
        capacity: session.capacity,
        pending: boxes.filter((box) => box.is_pending).length,
    };
    // "Daftarkan" di label (desktop) tersembunyi saat diam dan BERTUMPUK di sel label: tidak memakan lebar (R4 no. 1, D-372).
    const overlay = fit.chip?.kind === 'register' && !phone;

    return {
        range,
        shortRange,
        boxes,
        fit,
        showStatus,
        label,
        chipIsNew,
        detail,
        overlay,
    };
}
