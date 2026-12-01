import type { Ref } from 'react';
import {
    appointmentLabel,
    CALENDAR_TEXT,
} from '@/components/assistant-calendar/calendar-text';
import { statusStyle } from '@/components/assistant-calendar/calendar-status';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { CalendarAppointment } from '@/types/assistant-calendar';

type AppointmentCardProps = {
    appointment: CalendarAppointment;
    /** Panel detail pendaftaran ini sedang terbuka. */
    isOpen: boolean;
    /** Baru muncul setelah reload (mis. walk-in baru). */
    isNew: boolean;
    /** Roving tabindex: 0 untuk satu kartu aktif di seluruh kalender, selain itu -1. */
    tabIndex: 0 | -1;
    onOpen: (trigger: HTMLElement) => void;
    /** Kolom sempit (Week): badge status pindah ke baris sendiri agar nama pasien tetap terlihat (V4 T3). */
    compact?: boolean;
    ref?: Ref<HTMLButtonElement>;
};

/**
 * Kartu pasien di blok sesi (design/04 §14.5, D-310 butir 1, D-312 U4 (a)): satu pasien = satu tombol yang membuka panel
 * detail. Warna dari tone status, badge dan label dari server; tanpa jam, harga, atau aksi.
 */
export function AppointmentCard({
    appointment,
    isOpen,
    isNew,
    tabIndex,
    onOpen,
    compact = false,
    ref,
}: AppointmentCardProps) {
    const style = statusStyle(appointment.status);
    const Icon = style.icon;

    return (
        <button
            ref={ref}
            type="button"
            tabIndex={tabIndex}
            data-test={`calendar-card-${appointment.id}`}
            aria-label={appointmentLabel(
                appointment.queue_number,
                appointment.patient_name,
                appointment.status_label,
            )}
            aria-haspopup="dialog"
            aria-expanded={isOpen}
            onClick={(event) => onOpen(event.currentTarget)}
            className={cn(
                // Tinggi isi deterministik (kartu Hari 64px = min-h-16, ringkas 116px = min-h-29; `CARD_UNITS` di `calendar-geometry.ts`,
                // dijaga test) dan `shrink-0` agar kartu tidak menyusut di bingkai gulir flex. Keduanya ≥ target sentuh 44px.
                'flex w-full shrink-0 flex-col gap-1 rounded-lg border p-2 text-left outline-none',
                compact ? 'min-h-29' : 'min-h-16',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                'hover:bg-accent',
                style.card,
                isOpen && 'border-2 border-primary',
            )}
        >
            <span data-test="card-row-main" className="flex items-center gap-2">
                <span
                    data-test="card-status-icon"
                    className={cn(
                        'flex size-6 shrink-0 items-center justify-center rounded-md text-primary-foreground',
                        style.box,
                    )}
                >
                    <Icon aria-hidden="true" className="size-4" />
                </span>
                <span className="shrink-0 text-sm font-bold tabular-nums">
                    No. {appointment.queue_number}
                </span>
                {!compact && (
                    <span className="min-w-0 flex-1 truncate text-sm font-semibold">
                        {appointment.patient_name}
                    </span>
                )}
                {isNew && <NewBadge />}
                {!compact && (
                    <Badge tone={style.tone}>{appointment.status_label}</Badge>
                )}
            </span>
            {compact && (
                <>
                    <span
                        data-test="card-row-name"
                        className="flex w-full min-w-0"
                    >
                        <span className="min-w-0 flex-1 truncate text-sm font-semibold">
                            {appointment.patient_name}
                        </span>
                    </span>
                    <span data-test="card-row-status" className="flex">
                        <Badge tone={style.tone}>
                            {appointment.status_label}
                        </Badge>
                    </span>
                </>
            )}
            <span
                data-test="card-row-source"
                className="flex items-center gap-2 text-xs"
            >
                <span className="shrink-0 rounded-full border border-border bg-card px-2 text-foreground">
                    {appointment.source_short_label}
                </span>
                <span className="min-w-0 truncate text-muted-foreground">
                    {appointment.medical_record_number}
                </span>
            </span>
        </button>
    );
}

function NewBadge() {
    return (
        <Badge className="border-transparent bg-brand-pink-soft text-foreground">
            {CALENDAR_TEXT.newBadge}
        </Badge>
    );
}
