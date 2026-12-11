import type { ReactNode } from 'react';

import type { SessionCardSession } from '@/components/booking/session-card';
import {
    formatSessionTime,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import {
    formatLongDate,
    formatPlainTimeRange,
    formatWeekdayDayMonth,
} from '@/lib/format-date';

/**
 * Potongan bersama panel "Detail pendaftaran" dua varian booking (domains/04-booking/ui.md §2.1, §3.1, §6): dipindah dari
 * `pages/patient/booking/create.tsx` tanpa perubahan perilaku [D-129 butir 1C] dan dipakai juga `staff/walk-in/create`.
 */
export type BookingSelectionSession = SessionCardSession & {
    doctor_name: string;
};

/**
 * Fokus setelah sheet sukses tertutup (domains/04-booking/ui.md §2.1, D-119 butir 3): ke tombol kirim bila aktif; sesi terpilih sudah
 * dikosongkan sehingga tombol nonaktif dan tidak bisa difokus, jadi fokus ke alasan nonaktif tepat di atasnya.
 */
export function focusSubmitArea(event: Event): void {
    event.preventDefault();

    const submit = document.querySelector<HTMLButtonElement>(
        '[data-test="booking-submit"]',
    );
    const target =
        submit !== null && !submit.disabled
            ? submit
            : document.querySelector<HTMLElement>(
                  '[data-test="booking-submit-reason"]',
              );

    target?.focus();
}

/** "Selasa, 10 November 2026 · 08.00–12.00 WIB" (D-118 butir 8), zona cabang; rentang jam tidak dipatah. */
export function SessionSummaryText({
    session,
}: {
    session: BookingSelectionSession;
}) {
    return (
        <>
            {formatLongDate(session.starts_at, session.branch_timezone)} ·{' '}
            <span className="whitespace-nowrap">
                {formatSessionTime(session)}
            </span>
        </>
    );
}

/** Ringkasan pilihan ponsel "Sel 10 Nov · 08.00–12.00 · drg. Rina" (domains/04-booking/ui.md §6). */
export function mobileSelectionText(session: BookingSelectionSession): string {
    const zone = session.branch_timezone;
    const time = formatPlainTimeRange(
        sessionLocalTime(session.starts_at, zone),
        sessionLocalTime(session.ends_at, zone),
    );

    return `${formatWeekdayDayMonth(session.starts_at, zone)} · ${time} · ${session.doctor_name}`;
}

/** Baris sumur key-value ringkasan pilihan (domains/04-booking/ui.md §3.1). */
export function SummaryRow({
    label,
    testId,
    children,
}: {
    label: string;
    testId?: string;
    children: ReactNode;
}) {
    return (
        <>
            <dt className="text-muted-foreground">{label}</dt>
            <dd data-test={testId} className="font-medium">
                {children}
            </dd>
        </>
    );
}
