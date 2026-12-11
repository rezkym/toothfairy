import { SINGLE_CONTROL } from '@/components/assistant-calendar/appointment-card';
import type {
    ChipPlace,
    SessionChip,
    SessionFit,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    CALENDAR_TEXT,
    chipLabel,
    chipText,
} from '@/components/assistant-calendar/calendar-text';
import type { SessionChipDetail } from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Tinggi/letak tombol teks per tempat (D-366, D-371). Ponsel: target nyata 44px (sebaris = setinggi kotak `min-h-11`, di bawah
 * = `h-11`), tidak diperluas lewat `after:` agar tidak menimpa kotak di dekatnya; aturan muat tidak menaruhnya di kepala.
 */
function textButtonPlace(
    place: ChipPlace,
    fit: SessionFit,
    overlay: boolean,
    phone: boolean,
): string {
    if (overlay) {
        // Bertumpuk di sel label (D-372): menutup label selebar sel; latar sama dengan permukaan grid, tanpa z-index.
        return cn(
            // Sudut lurus: sudut membulat pada tombol 16px membiarkan ujung huruf label mengintip di sudut.
            // Tanpa padding kiri: teks rata dengan label yang ditutupnya (R4 putaran 2 P2-5).
            'col-start-1 row-start-1 w-full justify-start rounded-none bg-card px-0 hover:bg-card hover:text-foreground',
            place === 'head' && fit.showLabel ? 'h-4' : 'h-full',
        );
    }

    if (fit.summaryOnly) {
        // Ringkasan kolom sempit (D-372): ponsel memperluas area sentuh ke seluruh sesi + 2px (44px); `::after` relatif ke
        // wadah sesi (`absolute`), karena tombol sendiri tidak `relative`.
        return cn(
            'h-4 self-start px-0',
            phone && 'after:absolute after:inset-x-0 after:-inset-y-0.5',
        );
    }

    if (fit.singleControl) {
        return cn(SINGLE_CONTROL, 'px-1');
    }

    switch (place) {
        case 'head':
            return 'h-4 px-1';
        case 'inline':
            return 'h-auto self-stretch px-1';
        case 'below':
            // Tepi kiri teks rata dengan label dan kotak (R4 no. 13).
            return phone ? 'h-11 self-start px-0' : 'h-4 self-start px-0';
        case 'alone':
            return 'h-full self-start px-1';
    }
}

/**
 * Tombol teks sesi "+N lainnya" / "N pasien" / "Daftarkan" (domains/08-assistant-calendar/ui-calendar-grid.md §3.2, domains/08-assistant-calendar/ui.md §4, D-366): `Button` ghost tanpa
 * border, latar, atau pil; membuka panel daftar pasien sesi. "Daftarkan" di kepala/sebaris tampak saat hover/fokus di desktop.
 */
export function SessionTextButton({
    sessionId,
    chipRef,
    isNew,
    chip,
    place,
    fit,
    overlay,
    phone,
    compact,
    range,
    detail,
    onOpen,
}: {
    sessionId: number;
    chipRef: (element: HTMLButtonElement | null) => void;
    isNew: boolean;
    chip: SessionChip;
    place: ChipPlace;
    fit: SessionFit;
    overlay: boolean;
    phone: boolean;
    compact: boolean;
    range: string;
    detail: SessionChipDetail;
    onOpen: (trigger: HTMLElement) => void;
}) {
    return (
        <Button
            ref={chipRef}
            type="button"
            variant="ghost"
            size="sm"
            data-test={`calendar-session-chip-${sessionId}`}
            // Teks tampak "Baru" ikut di nama aksesibel (R2c S2, WCAG 2.5.3).
            aria-label={
                isNew
                    ? `${chipLabel(chip, range, detail)}, ${CALENDAR_TEXT.newBadge}`
                    : chipLabel(chip, range, detail)
            }
            onClick={(event) => onOpen(event.currentTarget)}
            className={cn(
                'shrink-0 rounded-sm text-xs font-medium tabular-nums',
                // Ponsel: lebar minimal 44px, target "+N" ≥ 44×44 (D-390); geometri menghitung 44 yang sama.
                phone && 'min-w-11',
                isNew && 'bg-brand-pink-soft',
                // Ringkasan kolom sempit: teks `--foreground` agar tombol terbedakan dari label sesi di atasnya (D-372).
                isNew || fit.summaryOnly
                    ? 'text-foreground'
                    : 'text-muted-foreground',
                overlay &&
                    'opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 focus-visible:opacity-100',
                textButtonPlace(place, fit, overlay, phone),
            )}
        >
            {chipText(chip, compact, fit.summaryPending)}
            {isNew && ` · ${CALENDAR_TEXT.newBadge}`}
        </Button>
    );
}
