import { statusStyle } from '@/components/assistant-calendar/calendar-status';
import {
    isSameSession,
    isValidTarget,
} from '@/components/assistant-calendar/calendar-drag';
import type { DragState } from '@/components/assistant-calendar/calendar-drag';
import {
    ghostPositionText,
    ghostSessionText,
} from '@/components/assistant-calendar/calendar-text';
import { formatSessionTime } from '@/components/sessions/session-options';
import { cn } from '@/lib/utils';

/** Teks bantu kecil di hantu (domains/08-assistant-calendar/ui.md §4 "Drag: hantu"); null bila di luar pita tanpa alasan. */
function helperText(state: DragState): string | null {
    const { over } = state;

    if (over === null) {
        return null;
    }

    if (!isValidTarget(state, over)) {
        return over.session.move_target.reason;
    }

    return isSameSession(state, over)
        ? ghostPositionText(state.position + 1)
        : ghostSessionText(
              formatSessionTime(over.session),
              over.session.remaining_capacity,
          );
}

/**
 * Hantu drag di `DragOverlay` (domains/08-assistant-calendar/ui-calendar-grid.md §3.6 "Mulai"): kotak yang sama dengan `--shadow-float` dan `scale` 1,02 tanpa
 * rotasi; tujuan terlarang diberi border `--destructive` + alasan server dan kursor terlarang. Dekoratif (pengumuman
 * lewat `aria-live` `@dnd-kit`).
 */
export function DragGhost({ state }: { state: DragState }) {
    const { appointment, over } = state;
    const style = statusStyle(appointment.status);
    const Icon = style.icon;
    const forbidden = over === null || !isValidTarget(state, over);
    const helper = helperText(state);

    return (
        <div
            data-test="calendar-drag-ghost"
            aria-hidden="true"
            className={cn(
                'flex scale-102 flex-col gap-0.5 rounded-sm px-2 py-1.5 shadow-float exact-glyphs',
                style.card,
                forbidden
                    ? 'cursor-not-allowed border-2 border-destructive'
                    : 'cursor-grabbing',
            )}
        >
            <span className="flex items-center gap-2">
                <Icon className={cn('size-4 shrink-0', style.iconColor)} />
                <span className="text-sm font-semibold text-foreground tabular-nums">
                    {appointment.queue_number}
                </span>
                <span className="min-w-0 flex-1 truncate text-sm font-semibold text-foreground">
                    {appointment.patient_name}
                </span>
            </span>
            {helper !== null && (
                <span
                    data-test="calendar-drag-ghost-helper"
                    className="text-xs text-foreground"
                >
                    {helper}
                </span>
            )}
        </div>
    );
}
