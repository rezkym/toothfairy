import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { formatSessionTime } from '@/components/sessions/session-options';
import { AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatWeekdayDayMonth } from '@/lib/format-date';
import type { CalendarWalkInAlternative } from '@/types/assistant-calendar';

/**
 * Sesi alternatif pada 422 kuota penuh (DL-42, domains/08-assistant-calendar/ui-panels.md §3.13; tampilan sama `staff/walk-in/create`): maks 5 tombol
 * dari server. Memilih satu mengganti sesi entri panel (tidak pindah tanggal di kalender).
 */
export function WalkInAlternatives({
    alternatives,
    onSelect,
}: {
    alternatives: CalendarWalkInAlternative[];
    onSelect: (alternative: CalendarWalkInAlternative) => void;
}) {
    if (alternatives.length === 0) {
        return (
            <AlertDescription>
                {PANEL_TEXT.walkIn.noAlternatives}
            </AlertDescription>
        );
    }

    return (
        <AlertDescription className="flex flex-col gap-2">
            <p className="font-medium">{PANEL_TEXT.walkIn.alternatives}</p>
            <ul className="flex flex-col gap-2">
                {alternatives.map((alternative) => (
                    <li key={alternative.id}>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-auto min-h-11 w-full flex-col items-start gap-0.5 bg-card py-2 text-left md:min-h-10"
                            onClick={() => onSelect(alternative)}
                        >
                            <span className="text-sm font-medium tabular-nums">
                                {formatWeekdayDayMonth(
                                    alternative.starts_at,
                                    alternative.branch_timezone,
                                )}{' '}
                                · {formatSessionTime(alternative)}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {PANEL_TEXT.walkIn.remainingShort(
                                    alternative.remaining_capacity,
                                )}
                            </span>
                        </Button>
                    </li>
                ))}
            </ul>
        </AlertDescription>
    );
}
