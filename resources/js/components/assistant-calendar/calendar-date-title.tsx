import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { id as indonesian } from 'react-day-picker/locale';
import { dateTriggerLabel } from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { calendarDateToLocal, localToCalendarDate } from '@/lib/format-date';
import { cn } from '@/lib/utils';

type CalendarDateTitleProps = {
    /** Teks judul yang tampak: tanggal lengkap (Hari) atau rentang (Week); ponsel memakai bentuk pendek. */
    title: string;
    /** Tanggal lengkap untuk `aria-label` (selalu lengkap). */
    fullTitle: string;
    /** Ponsel: teks 16px (V5b N3). */
    compact?: boolean;
    /** Tanggal terpilih `Y-m-d`. */
    value: string;
    /** `calendar.today` (penanda hari ini di kalender). */
    today: string;
    onChange: (date: string) => void;
};

/**
 * Tanggal sebagai judul toolbar (domains/08-assistant-calendar/ui.md §2.2, D-319 (4)): `Button` `ghost` 20px/600 + `ChevronDown` yang membuka
 * popover kalender yang sama dengan `DatePickerFilter` (`required`, mode `single`, Senin di depan, locale Indonesia).
 * Esc menutup dan fokus kembali ke tombol (Radix Popover).
 */
export function CalendarDateTitle({
    title,
    fullTitle,
    compact = false,
    value,
    today,
    onChange,
}: CalendarDateTitleProps) {
    const [open, setOpen] = useState(false);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    data-test="calendar-date-title"
                    aria-label={dateTriggerLabel(fullTitle, title)}
                    className={cn(
                        'h-11 w-full min-w-0 justify-start gap-1 font-semibold text-foreground md:h-10',
                        // Ponsel: `px-1!` mengalahkan padding bawaan tombol ber-ikon (`px-3`) agar judul muat utuh di 390 (D-329).
                        compact ? 'px-1! text-base' : 'px-2 text-xl',
                    )}
                >
                    <span className="truncate">{title}</span>
                    <ChevronDown aria-hidden="true" className="size-4" />
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                collisionPadding={16}
                className="w-auto p-0"
            >
                <Calendar
                    mode="single"
                    required
                    selected={calendarDateToLocal(value)}
                    onSelect={(_, day) => {
                        const next = localToCalendarDate(day);

                        setOpen(false);

                        if (next !== value) {
                            onChange(next);
                        }
                    }}
                    defaultMonth={calendarDateToLocal(value)}
                    today={calendarDateToLocal(today)}
                    locale={indonesian}
                    weekStartsOn={1}
                />
            </PopoverContent>
        </Popover>
    );
}
