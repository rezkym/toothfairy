import { ChevronLeft, ChevronRight } from 'lucide-react';
import {
    nextLabel,
    previousLabel,
} from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import type { CalendarView } from '@/types/assistant-calendar';

/** Panah tanggal sebelumnya/berikutnya (domains/08-assistant-calendar/ui.md §2.2): satu hari (Hari) atau satu minggu (Week). */
export function ToolbarArrows({
    view,
    onShift,
}: {
    view: CalendarView;
    onShift: (direction: -1 | 1) => void;
}) {
    return (
        <div
            data-toolbar-item="arrows"
            className="flex shrink-0 items-center gap-1"
        >
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="size-11 md:size-10"
                aria-label={previousLabel(view)}
                onClick={() => onShift(-1)}
            >
                <ChevronLeft aria-hidden="true" className="size-4" />
            </Button>
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="size-11 md:size-10"
                aria-label={nextLabel(view)}
                onClick={() => onShift(1)}
            >
                <ChevronRight aria-hidden="true" className="size-4" />
            </Button>
        </div>
    );
}
