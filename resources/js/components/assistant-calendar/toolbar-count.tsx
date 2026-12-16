import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { cn } from '@/lib/utils';

/** Hitungan pendaftaran tampilan (domains/08-assistant-calendar/ui.md §2.2): angka besar di desktop, ringkas di baris kecil ponsel (V5b N3). */
export function ToolbarCount({
    count,
    phone,
    className,
}: {
    count: number;
    phone: boolean;
    className?: string;
}) {
    return (
        <p
            aria-live="polite"
            aria-atomic="true"
            data-test="calendar-count"
            className={cn(
                'flex items-baseline gap-1.5 whitespace-nowrap',
                className,
            )}
        >
            <span
                className={cn(
                    'tabular-nums',
                    phone ? 'text-sm font-semibold' : 'text-2xl font-bold',
                )}
            >
                {count}
            </span>{' '}
            <span className="text-sm text-muted-foreground">
                {CALENDAR_TEXT.appointmentsUnit}
            </span>
        </p>
    );
}
