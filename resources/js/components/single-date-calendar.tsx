import { getDefaultClassNames } from 'react-day-picker';
import { id as indonesian } from 'react-day-picker/locale';
import { Calendar } from '@/components/ui/calendar';
import { calendarDateToLocal, localToCalendarDate } from '@/lib/format-date';
import { cn } from '@/lib/utils';

type SingleDateCalendarProps = {
    /** Tanggal kalender `Y-m-d` yang terpilih; `null` = belum ada. */
    value: string | null;
    /** Dipanggil dengan `Y-m-d` saat sebuah hari diklik, termasuk hari yang sudah terpilih. */
    onSelect: (value: string) => void;
    /** Hari ini `Y-m-d` menurut zona klinik (`todayInZone`); ditandai di kalender. */
    today: string;
    /** Batas bawah dan atas `Y-m-d`; hari batas sendiri tetap bisa dipilih. */
    min?: string;
    max?: string;
    /** Bulan yang dibuka pertama (`Y-m-d`); bawaan bulan `value`, lalu bulan `today`. */
    defaultMonth?: string;
    /** Dropdown bulan dan tahun untuk lompat jauh (mis. tanggal lahir); rentang tahun lihat `yearRange`. */
    yearNavigation?: { fromYear: number };
};

const yearOf = (date: string): number => Number(date.slice(0, 4));

/**
 * Rentang tahun dropdown: dari `fromYear` sampai tahun `today`. Tahun nilai tersimpan dan tahun bulan yang dibuka ikut
 * melebar agar nilai di luar rentang tetap dapat dibuka dan dipilih ulang. `startMonth`/`endMonth` wajib eksplisit:
 * bawaan react-day-picker 100 tahun ke belakang.
 */
function yearRange(
    fromYear: number,
    today: string,
    opened: string,
    value: string | null,
): { startMonth: Date; endMonth: Date } {
    const years = [yearOf(opened), ...(value === null ? [] : [yearOf(value)])];

    return {
        startMonth: new Date(Math.min(fromYear, ...years), 0, 1),
        endMonth: new Date(Math.max(yearOf(today), ...years), 11, 1),
    };
}

const defaultClassNames = getDefaultClassNames();

/**
 * Dropdown bulan/tahun setinggi `--cell-size` (44px di ponsel, 36px mulai 768px), bukan `h-8` bawaan kit. `classNames`
 * menimpa seluruh kunci, jadi kelas dasar disalin dari `ui/calendar.tsx` (kunci `classNames` yang sama:
 * `dropdown_root` dan `caption_label`); ubah keduanya bersama bila kit berubah.
 */
const DROPDOWN_CLASS_NAMES = {
    dropdown_root: cn(
        'relative h-(--cell-size) rounded-md border border-input shadow-xs has-focus:border-ring',
        defaultClassNames.dropdown_root,
    ),
    caption_label: cn(
        'flex h-full items-center gap-1 rounded-md pr-1 pl-2 text-sm font-medium select-none [&>svg]:size-3.5 [&>svg]:text-muted-foreground',
        defaultClassNames.caption_label,
    ),
};

/**
 * Kalender satu tanggal untuk formulir (`DateField`) dan filter (`DatePickerFilter`): `Calendar` kit mode `single`,
 * locale Indonesia, Senin di awal pekan. Semua tanggal masuk dan keluar sebagai `Y-m-d`; konversi ke `Date` lokal hanya
 * lewat `calendarDateToLocal`/`localToCalendarDate`.
 */
export function SingleDateCalendar({
    value,
    onSelect,
    today,
    min,
    max,
    defaultMonth,
    yearNavigation,
}: SingleDateCalendarProps) {
    const opened = defaultMonth ?? value ?? today;
    const limits = [
        ...(min ? [{ before: calendarDateToLocal(min) }] : []),
        ...(max ? [{ after: calendarDateToLocal(max) }] : []),
    ];

    return (
        <Calendar
            mode="single"
            selected={value === null ? undefined : calendarDateToLocal(value)}
            onSelect={(_, day) => onSelect(localToCalendarDate(day))}
            defaultMonth={calendarDateToLocal(opened)}
            today={calendarDateToLocal(today)}
            locale={indonesian}
            weekStartsOn={1}
            disabled={limits.length > 0 ? limits : undefined}
            {...(yearNavigation && {
                captionLayout: 'dropdown',
                classNames: DROPDOWN_CLASS_NAMES,
                ...yearRange(yearNavigation.fromYear, today, opened, value),
            })}
        />
    );
}
