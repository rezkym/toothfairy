import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import type { CalendarView } from '@/types/assistant-calendar';

/** Segmen Hari/Minggu: item aktif `bg-tab-active` seperti filter periode laporan (design/04 §14.2, §1). */
const SEGMENT =
    'h-11 flex-1 rounded-full px-3 text-sm first:rounded-full last:rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

/** Segmen tampilan Hari/Minggu (design/04 §14.2). */
export function ToolbarViewToggle({
    view,
    phone,
    onChange,
}: {
    view: CalendarView;
    phone: boolean;
    onChange: (view: CalendarView) => void;
}) {
    return (
        <ToggleGroup
            type="single"
            data-toolbar-item="view"
            data-test="calendar-view"
            aria-label={CALENDAR_TEXT.viewGroupLabel}
            value={view}
            onValueChange={(next) => {
                if (next !== '') {
                    onChange(next as CalendarView);
                }
            }}
            className="shrink-0 gap-1 rounded-full bg-muted"
        >
            <ToggleGroupItem
                value="day"
                className={cn(SEGMENT, phone && 'px-2')}
            >
                {CALENDAR_TEXT.viewDay}
            </ToggleGroupItem>
            <ToggleGroupItem
                value="week"
                className={cn(SEGMENT, phone && 'px-2')}
            >
                {CALENDAR_TEXT.viewWeek}
            </ToggleGroupItem>
        </ToggleGroup>
    );
}
