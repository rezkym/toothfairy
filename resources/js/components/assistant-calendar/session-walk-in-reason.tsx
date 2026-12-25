import { spacingPx } from '@/components/assistant-calendar/spacing-px';
import type { CalendarSession } from '@/types/assistant-calendar';

/** Ruang minimal untuk teks alasan walk-in: jarak `gap-1` 4px + satu baris `h-4` 16px (V5c N10, D-371). */
const REASON_ROOM_PX = spacingPx(5);

/**
 * Alasan walk-in di sisa ruang sesi, tampak saat hover/fokus: hanya bila sisa ruang ≥ jarak + satu baris teks (V5c N10);
 * selain itu alasan cukup di title/aria-label sesi. Pita tujuan sesi kosong tidak menampilkannya (D-328).
 */
export function SessionWalkInReason({
    session,
    emptyTarget,
    spareHeight,
}: {
    session: CalendarSession;
    emptyTarget: boolean;
    spareHeight: number;
}) {
    if (
        emptyTarget ||
        session.walk_in.available ||
        session.walk_in.reason === null ||
        spareHeight < REASON_ROOM_PX
    ) {
        return null;
    }

    return (
        <p
            data-test="calendar-free-space"
            aria-disabled="true"
            className="h-4 shrink-0 truncate px-1 text-xs leading-4 text-muted-foreground opacity-0 group-focus-within:opacity-100 group-hover:opacity-100"
        >
            {session.walk_in.reason}
        </p>
    );
}
