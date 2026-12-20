import { CalendarClock, Check, Hourglass, MoveRight, X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { statusStyle } from '@/components/assistant-calendar/calendar-status';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type {
    CalendarAppointment,
    CalendarAppointmentStatus,
    CalendarPendingAppointment,
} from '@/types/assistant-calendar';

/**
 * Anatomi kotak (domains/08-assistant-calendar/ui-calendar-grid.md §3.4) versi lebar panel daftar sesi (domains/08-assistant-calendar/ui-panels.md §3.9): latar `-soft` tone status, ikon tanpa kotak,
 * titik `-solid` + teks status. Peta warna sama dengan kotak di grid (`statusStyle`, D-363/D-364).
 */
function lookOf(status: CalendarAppointmentStatus): {
    icon: LucideIcon;
    surface: string;
    iconColor: string;
    dot: string;
} {
    const style = statusStyle(status);

    return {
        icon: style.icon,
        surface: style.card,
        iconColor: style.iconColor,
        dot: style.dot,
    };
}

// Baris boleh pecah dua (V5 B6): di ponsel tombol buka selebar baris (`basis-full`) dan aksi turun ke baris kedua
// rata kanan; mulai 768px satu baris.
const ROW_LAYOUT = 'flex flex-wrap items-center gap-1 rounded-sm';
const ROW_ACTIONS = 'ml-auto flex shrink-0 items-center gap-1';
const ROW_BUTTON =
    'flex min-h-11 basis-full md:basis-0 min-w-0 flex-1 items-center gap-2 rounded-sm px-2 py-1.5 text-left outline-none hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid';

/** `aria-label` kotak (domains/08-assistant-calendar/ui.md §4 "Kotak"). */
export function boxLabel(box: CalendarAppointment): string {
    return `No. ${box.queue_number}, ${box.patient_name}, ${box.status_label}, ${box.source_label}`;
}

/** Baris kotak berantrean: klik/Enter membuka panel detail; "Pindahkan {nama}" bila `can_drag`. */
export function QueuedRow({
    box,
    onOpen,
    onMove,
}: {
    box: CalendarAppointment;
    onOpen: (trigger: HTMLElement) => void;
    onMove: (trigger: HTMLElement) => void;
}) {
    const look = lookOf(box.status);
    const Icon = look.icon;

    return (
        <li
            data-appointment-id={box.id}
            className={cn(ROW_LAYOUT, look.surface)}
        >
            <button
                type="button"
                aria-label={boxLabel(box)}
                title={box.patient_name}
                data-test="session-row-open"
                className={ROW_BUTTON}
                onClick={(event) => onOpen(event.currentTarget)}
            >
                <Icon
                    aria-hidden
                    className={cn('size-4 shrink-0', look.iconColor)}
                />
                <span className="text-sm font-semibold text-foreground tabular-nums">
                    {box.queue_number}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-foreground">
                        {box.patient_name}
                    </span>
                    <span className="block truncate text-xs text-muted-foreground tabular-nums">
                        {`${box.source_short_label} · ${box.medical_record_number}`}
                    </span>
                </span>
                <span className="flex shrink-0 items-center gap-1.5 text-xs font-medium text-foreground">
                    <span
                        aria-hidden
                        className={cn('size-1.5 rounded-full', look.dot)}
                    />
                    {box.status_label}
                </span>
            </button>
            {box.can_drag && (
                <div data-test="session-row-actions" className={ROW_ACTIONS}>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-11 shrink-0 md:size-8"
                        aria-label={PANEL_TEXT.sessionList.moveRow(
                            box.patient_name,
                        )}
                        onClick={(event) => onMove(event.currentTarget)}
                    >
                        <MoveRight aria-hidden />
                    </Button>
                </div>
            )}
        </li>
    );
}

/**
 * Baris kotak menunggu persetujuan (domains/08-assistant-calendar/ui-calendar-grid.md §3.5): latar `--card`, border putus-putus `--input`, tanpa nomor, badge
 * "Belum disetujui", label "Pindah jadwal" (D-323); di panel Setujui/Tolak selalu tampak (domains/08-assistant-calendar/ui-panels.md §3.9).
 */
export function PendingRow({
    box,
    sessionTime,
    approving,
    onOpen,
    onApprove,
    onReject,
}: {
    box: CalendarPendingAppointment;
    sessionTime: string;
    approving: boolean;
    onOpen: (trigger: HTMLElement) => void;
    /** Pemicu = tombol Setujui: fokus kembali ke sini setelah dialog setujui ditutup (D-847). */
    onApprove: (trigger: HTMLElement) => void;
    onReject: (trigger: HTMLElement) => void;
}) {
    const label = PANEL_TEXT.sessionList.pendingLabel(
        box.patient_name,
        sessionTime,
        box.is_reschedule_request,
    );

    return (
        <li
            data-appointment-id={box.id}
            // Putus-putus 2px, sama kotak menunggu di kalender (R2-REVIEW R10).
            className={cn(
                ROW_LAYOUT,
                'border-2 border-dashed border-input bg-card',
            )}
        >
            <button
                type="button"
                aria-label={label}
                title={box.patient_name}
                data-test="session-row-open"
                className={ROW_BUTTON}
                onClick={(event) => onOpen(event.currentTarget)}
            >
                <Hourglass
                    aria-hidden
                    className="size-4 shrink-0 text-muted-foreground"
                />
                <span className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">
                    {box.patient_name}
                </span>
                {box.is_reschedule_request && (
                    <span className="flex shrink-0 items-center gap-1 text-xs font-medium text-muted-foreground">
                        <CalendarClock aria-hidden className="size-3.5" />
                        {PANEL_TEXT.detail.rescheduleRequest}
                    </span>
                )}
                <Badge tone="warning" className="shrink-0">
                    {PANEL_TEXT.sessionList.notApproved}
                </Badge>
            </button>
            {(box.can_approve || box.can_reject) && (
                <div data-test="session-row-actions" className={ROW_ACTIONS}>
                    {box.can_approve && (
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-11 shrink-0 md:size-8"
                            aria-label={PANEL_TEXT.sessionList.approve(
                                box.patient_name,
                            )}
                            disabled={approving}
                            onClick={(event) => onApprove(event.currentTarget)}
                        >
                            {approving ? <Spinner /> : <Check aria-hidden />}
                        </Button>
                    )}
                    {box.can_reject && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-11 shrink-0 md:size-8"
                            aria-label={PANEL_TEXT.sessionList.reject(
                                box.patient_name,
                            )}
                            disabled={approving}
                            onClick={(event) => onReject(event.currentTarget)}
                        >
                            <X aria-hidden />
                        </Button>
                    )}
                </div>
            )}
        </li>
    );
}
