import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { sessionLabel } from '@/components/assistant-calendar/panels/move-dialog-choice';
import { Button } from '@/components/ui/button';
import type {
    CalendarSession,
    CalendarWalkInAlternative,
} from '@/types/assistant-calendar';

/** Sesi alternatif DL-42 pada 422 kuota penuh (maks 5 dari server): memilih = ganti sesi tujuan di dialog. */
export function MoveAlternatives({
    alternatives,
    origin,
    onSelect,
}: {
    alternatives: CalendarWalkInAlternative[];
    origin: CalendarSession;
    onSelect: (alternative: CalendarWalkInAlternative) => void;
}) {
    return (
        <div className="flex flex-col gap-2">
            <p className="font-medium">{PANEL_TEXT.move.alternatives}</p>
            <ul className="flex flex-col gap-2">
                {alternatives.map((item) => (
                    <li key={item.id}>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-auto min-h-11 w-full flex-col items-start gap-0.5 bg-card py-2 text-left md:min-h-10"
                            onClick={() => onSelect(item)}
                        >
                            <span className="text-sm font-medium tabular-nums">
                                {sessionLabel(item, origin)}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {`${item.doctor_name} · ${item.branch_name} · ${PANEL_TEXT.walkIn.remainingShort(item.remaining_capacity)}`}
                            </span>
                        </Button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
