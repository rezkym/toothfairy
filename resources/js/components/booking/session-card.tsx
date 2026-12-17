import type { ReactNode } from 'react';

import { patientDelayText } from '@/components/appointments/queue-today';
import { RemainingCapacity } from '@/components/appointments/remaining-capacity';
import {
    formatSessionTime,
    SESSION_STATE_TONE,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

/** Bagian `sessions` kontrak jadwal publik [D-105] yang dibutuhkan kartu; waktu ISO-8601 UTC. */
export type SessionCardSession = {
    id: number;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    capacity: number;
    remaining_capacity: number;
    is_full: boolean;
    state: string;
    state_label: string;
    is_running: boolean;
    is_finished: boolean;
    can_book: boolean;
    /** Menit jadwal mundur aktif; `null`/kosong = tidak ada (domains/05-queue/spec.md §4). */
    delay_minutes?: number | null;
};

type SessionCardProps = {
    session: SessionCardSession;
    selected?: boolean;
    /** Nama pasien terpilih yang sudah punya pendaftaran aktif di sesi ini (state "Sudah terdaftar"). */
    registeredPatientName?: string | null;
    /** Tanpa `onSelect` kartu hanya-baca [D-107 butir 2]; dengan `onSelect` kartu menjadi `radio`. */
    onSelect?: () => void;
    /** Kaki kartu baca-saja (indikator kesegaran jadwal publik, D-158), baris tersendiri di bawah isi. */
    footer?: ReactNode;
    /** Tampilkan kalimat jadwal mundur untuk pasien [D-716]; tidak dipasang halaman walk-in petugas. */
    showDelay?: boolean;
};

/**
 * Badge kartu dengan prioritas D-107 butir 3c: ditutup/dibatalkan (label server) > Selesai > Penuh > Sedang berjalan;
 * tone mengikuti design/04-components/02-cards-alerts-badges.md §8.2.
 */
function sessionBadge(
    session: SessionCardSession,
): { label: string; tone: BadgeTone } | null {
    if (session.state !== 'open') {
        return {
            label: session.state_label,
            tone: SESSION_STATE_TONE[session.state] ?? 'neutral',
        };
    }

    if (session.is_finished) {
        return { label: 'Selesai', tone: 'neutral' };
    }

    if (session.is_full) {
        return { label: 'Penuh', tone: 'neutral' };
    }

    if (session.is_running) {
        return { label: 'Sedang berjalan', tone: 'brand' };
    }

    return null;
}

/**
 * Kartu sesi (domains/04-booking/ui.md §3.1): jam di zona cabang + cabang, sisa kuota di kanan, dan state
 * Tersedia/Terpilih/Tinggal 1/Penuh/Ditutup-dibatalkan-selesai/Sudah terdaftar/Sedang berjalan.
 */
export function SessionCard({
    session,
    selected = false,
    registeredPatientName = null,
    onSelect,
    footer,
    showDelay = false,
}: SessionCardProps) {
    const badge = sessionBadge(session);
    const unavailable = badge !== null && badge.tone !== 'brand';
    const registered = registeredPatientName !== null;
    const selectable = session.can_book && !registered;
    const interactive = onSelect !== undefined;

    const className = cn(
        'flex w-full items-start justify-between gap-3 rounded-2xl border p-4 text-left',
        interactive &&
            'outline-none focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
        registered
            ? 'border-dashed border-danger-solid bg-card'
            : selected
              ? 'border-l-3 border-border border-l-primary bg-primary-soft'
              : unavailable
                ? 'border-border bg-muted'
                : cn('border-border bg-card', interactive && 'hover:bg-accent'),
        interactive && !selectable && 'cursor-not-allowed',
    );

    const content = (
        <>
            {/* `flex-1`: kolom kiri tidak memperlebar dirinya ke lebar kalimat, jadi kuota tetap di kanan atas pada kartu baca-saja yang `flex-wrap`. */}
            <span className="flex min-w-0 flex-1 flex-col gap-1">
                <span className="text-base leading-6 font-semibold">
                    {formatSessionTime(session)}
                </span>
                <span className="text-sm leading-5 text-muted-foreground">
                    {session.branch_name}
                </span>
                {badge && (
                    <Badge tone={badge.tone} className="mt-1">
                        {badge.label}
                    </Badge>
                )}
                {!badge && session.remaining_capacity === 1 && (
                    <span className="text-sm leading-5 font-medium text-warning-foreground">
                        Tinggal 1
                    </span>
                )}
                {showDelay && session.delay_minutes != null && (
                    <span
                        data-test={`session-card-delay-${session.id}`}
                        className="text-sm leading-5"
                    >
                        {patientDelayText(session.delay_minutes)}
                    </span>
                )}
                {registered && (
                    <span className="text-sm leading-5 text-danger-foreground">
                        {registeredPatientName} sudah terdaftar di sesi ini
                    </span>
                )}
            </span>
            <RemainingCapacity
                remaining={session.remaining_capacity}
                capacity={session.capacity}
            />
        </>
    );

    if (!interactive) {
        return (
            <div
                data-test={`session-card-${session.id}`}
                className={cn(className, footer !== undefined && 'flex-wrap')}
            >
                {content}
                {footer !== undefined && (
                    <div className="basis-full">{footer}</div>
                )}
            </div>
        );
    }

    return (
        <button
            type="button"
            role="radio"
            data-test={`session-card-${session.id}`}
            aria-checked={selected}
            aria-disabled={selectable ? undefined : true}
            onClick={selectable ? onSelect : undefined}
            className={className}
        >
            {content}
        </button>
    );
}
