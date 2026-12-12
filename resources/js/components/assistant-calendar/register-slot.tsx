import { Plus } from 'lucide-react';
import {
    CALENDAR_TEXT,
    walkInButtonLabel,
} from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { CalendarSession } from '@/types/assistant-calendar';

/**
 * Slot "Daftarkan" (domains/08-assistant-calendar/ui-calendar-grid.md §3.3, D-367): baris tipis 24px di sisa ruang sesi di bawah kotak. Desktop tampak hanya saat
 * hover/fokus di rentang sesi (garis putus-putus 1px `--input`); ponsel selalu tampak sebagai "+ Daftarkan" tanpa garis,
 * minimal 44px. Selalu fokusabel dengan nama lengkap.
 */
export function RegisterSlot({
    session,
    range,
    phone,
    onOpenWalkIn,
}: {
    session: CalendarSession;
    range: string;
    phone: boolean;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
}) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            data-test="calendar-free-space"
            aria-label={walkInButtonLabel(range, session.remaining_capacity)}
            onClick={(event) => onOpenWalkIn(session, event.currentTarget)}
            className={cn(
                'w-full shrink-0 justify-start gap-1 rounded-sm px-2 text-xs text-muted-foreground',
                // Desktop: slot tipis 24px; hover tetap putih dengan garis lebih gelap (bukan blok abu besar).
                phone
                    ? 'h-11'
                    : 'h-6 border border-dashed border-input opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 hover:border-muted-foreground hover:bg-card focus-visible:opacity-100',
            )}
        >
            <Plus aria-hidden="true" />
            {CALENDAR_TEXT.registerShort}
        </Button>
    );
}
