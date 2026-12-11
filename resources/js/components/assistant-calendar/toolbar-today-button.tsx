import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Tombol "Hari ini" (domains/08-assistant-calendar/ui.md §2.2): nonaktif saat tanggal tampilan sudah hari ini. */
export function ToolbarTodayButton({
    phone,
    disabled,
    onClick,
}: {
    phone: boolean;
    disabled: boolean;
    onClick: () => void;
}) {
    return (
        <Button
            data-toolbar-item="today"
            type="button"
            variant="outline"
            className={cn('h-11 shrink-0 md:h-10', phone && 'px-2')}
            disabled={disabled}
            onClick={onClick}
        >
            {CALENDAR_TEXT.todayButton}
        </Button>
    );
}
