import { Sparkles } from 'lucide-react';
import type { HTMLAttributes, KeyboardEvent, Ref } from 'react';
import {
    appointmentLabel,
    CALENDAR_TEXT,
} from '@/components/assistant-calendar/calendar-text';
import {
    appointmentNeeds,
    newBadgeFits,
    statusFits,
} from '@/components/assistant-calendar/calendar-geometry';
import { statusStyle } from '@/components/assistant-calendar/calendar-status';
import { Badge } from '@/components/ui/badge';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { CalendarAppointment } from '@/types/assistant-calendar';

/**
 * Kontrol tunggal setinggi pita 40px di ponsel: area sentuh diperluas 2px atas-bawah menjadi 44px (domains/08-assistant-calendar/ui.md §6.2). Satu
 * konstanta untuk kotak, chip, dan area "Daftarkan" (R2 R12).
 */
export const SINGLE_CONTROL =
    'relative h-full after:absolute after:inset-x-0 after:-inset-y-0.5';

/** `full` = biasa; `narrow` = Week/lajur beririsan (teks status sr-only); `tiny` = lebar < 120px (nomor + inisial). */
export type BoxVariant = 'full' | 'narrow' | 'tiny';

type AppointmentCardProps = {
    appointment: CalendarAppointment;
    /** Panel detail pendaftaran ini sedang terbuka. */
    isOpen: boolean;
    /** Baru muncul setelah walk-in/pindah sesi. */
    isNew: boolean;
    /** Roving tabindex: 0 untuk satu kotak aktif di seluruh kalender, selain itu -1. */
    tabIndex: 0 | -1;
    onOpen: (trigger: HTMLElement) => void;
    variant: BoxVariant;
    /** Ponsel (<768px): tinggi 44px. */
    phone: boolean;
    /**
     * Lebar kotak perkiraan dari aturan muat (D-377); teks status tampak hanya bila nama tetap ≥ 48px. `null`/tanpa nilai =
     * lebar belum diketahui (tampak).
     */
    cardPx?: number | null;
    /**
     * Keputusan teks status SESI (D-378 (b)): `false` = semua kotak sesi ini hanya ikon + titik (status tetap di `title`,
     * `aria-label`, sr-only). Tanpa nilai = hanya aturan per kotak.
     */
    showStatus?: boolean;
    /** Kontrol tunggal setinggi pita (ponsel, pita < 52px; domains/08-assistant-calendar/ui-calendar-grid.md §3.1): tinggi mengikuti pita. */
    fill?: boolean;
    /** Kotak sedang diambil (drag) atau menunggu dialog pindah: tampil sebagai bayangan di tempatnya. */
    isDragSource?: boolean;
    /** Pendengar sensor `@dnd-kit` (pointer/keyboard) dan atribut aksesibilitasnya; hanya untuk kotak `can_drag`. */
    dragProps?: HTMLAttributes<HTMLButtonElement>;
    ref?: Ref<HTMLButtonElement>;
};

/**
 * Kotak janji temu satu baris (domains/08-assistant-calendar/ui-calendar-grid.md §3.4, D-313, D-360, D-363): satu-satunya permukaan di grid kalender. Latar lembut per
 * status, ikon status kecil tanpa kotak, nomor antrean, nama, titik + teks status senada. No. RM dan sumber hanya di
 * `aria-label`/panel. Kotak `can_drag` bisa diambil dengan pointer atau Spasi
 * (design/06-accessibility.md §Kalender asisten); Spasi tidak membuka panel, Enter membuka panel.
 */
export function AppointmentCard({
    appointment,
    isOpen,
    isNew,
    tabIndex,
    onOpen,
    variant,
    phone,
    fill = false,
    cardPx = null,
    showStatus: sessionStatus = true,
    isDragSource = false,
    dragProps,
    ref,
}: AppointmentCardProps) {
    const getInitials = useInitials();
    const style = statusStyle(appointment.status);
    const Icon = style.icon;
    const canDrag = appointment.can_drag;
    const inService = appointment.status === 'in_service';
    // Teks status tampak (D-377, D-378 (b)): seragam per sesi, varian penuh, dan nama tetap ≥ 48px dengan status tampil.
    const needs = appointmentNeeds(
        appointment.queue_number,
        appointment.status,
    );
    const showStatus =
        sessionStatus && variant === 'full' && statusFits(cardPx, needs);
    const showBadge = isNew && newBadgeFits(cardPx, needs, showStatus);
    const showSparkles = isNew && !showBadge;
    const background = showSparkles ? 'bg-brand-pink-soft' : style.card;

    function onKeyUp(event: KeyboardEvent<HTMLButtonElement>): void {
        // Spasi pada kotak yang bisa diambil = ambil (sensor keyboard); tombol bawaan tidak boleh ikut membuka panel.
        if (canDrag && event.code === 'Space') {
            event.preventDefault();
        }
    }

    return (
        <button
            ref={ref}
            type="button"
            {...dragProps}
            tabIndex={tabIndex}
            data-test={`calendar-card-${appointment.id}`}
            aria-label={appointmentLabel(
                appointment.queue_number,
                appointment.patient_name,
                appointment.status_label,
                appointment.source_label,
                isNew,
            )}
            // Teks status bisa tidak tampak (varian sempit, atau nama tidak muat dengan status, D-377), jadi `title`
            // menyebutnya (R4 no. 4): "Nama · Status".
            title={`${appointment.patient_name} · ${appointment.status_label}${isNew ? `, ${CALENDAR_TEXT.newBadge}` : ''}`}
            aria-haspopup="dialog"
            aria-expanded={isOpen}
            onClick={(event) => onOpen(event.currentTarget)}
            onKeyUp={onKeyUp}
            className={cn(
                'flex w-full shrink-0 items-center gap-2 rounded-sm px-2 py-1.5 text-left outline-none',
                boxHeight(phone, fill),
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                // Hover tidak menghapus warna status (D-364): cincin 1px --input.
                'hover:ring-1 hover:ring-input',
                canDrag ? 'cursor-grab' : 'cursor-pointer',
                isDragSource
                    ? 'border border-dashed border-input bg-muted'
                    : background,
                isOpen && 'ring-2 ring-primary hover:ring-2 hover:ring-primary',
            )}
        >
            <Icon
                data-test="card-status-icon"
                aria-hidden="true"
                className={cn('size-4 shrink-0', style.iconColor)}
            />
            <span
                data-test="card-number"
                className="shrink-0 text-sm font-semibold text-foreground tabular-nums"
            >
                {appointment.queue_number}
            </span>
            <span
                data-test="card-name"
                // Sedang Diperiksa: nama tebal di atas tint --primary-soft, tanpa lapis tambahan (D-364).
                className={cn(
                    'min-w-0 flex-1 truncate text-sm text-foreground',
                    inService ? 'font-semibold' : 'font-medium',
                )}
            >
                {variant === 'tiny'
                    ? getInitials(appointment.patient_name)
                    : appointment.patient_name}
            </span>
            {showBadge && (
                <Badge className="shrink-0 border-transparent bg-brand-pink-soft text-foreground">
                    {CALENDAR_TEXT.newBadge}
                </Badge>
            )}
            <span className="flex shrink-0 items-center gap-1.5">
                {showSparkles ? (
                    <Sparkles
                        data-test="card-new-icon"
                        aria-hidden="true"
                        className="-mx-0.75 size-3 shrink-0 text-foreground"
                    />
                ) : (
                    <span
                        data-test="card-status-dot"
                        aria-hidden="true"
                        className={cn('size-1.5 rounded-full', style.dot)}
                    />
                )}
                <span
                    data-test="card-status-text"
                    className={cn(
                        'text-xs font-medium',
                        style.iconColor,
                        !showStatus && 'sr-only',
                    )}
                >
                    {appointment.status_label}
                </span>
            </span>
        </button>
    );
}

function boxHeight(phone: boolean, fill: boolean): string {
    if (fill) {
        return SINGLE_CONTROL;
    }

    return phone ? 'min-h-11' : 'h-8';
}
