import { CalendarDays, ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ClearDateButton } from '@/components/date-filter-popover';
import { SingleDateCalendar } from '@/components/single-date-calendar';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { formatShortDate, todayInZone } from '@/lib/format-date';
import { cn } from '@/lib/utils';

/** Teks tombol saat belum ada tanggal. Larangan frasa ini hanya berlaku untuk tombol filter daftar (design/05-ux-writing.md §7). */
export const EMPTY_DATE_LABEL = 'Pilih tanggal';

/** Tahun paling awal dropdown tanggal lahir; tahun akhirnya tahun berjalan menurut zona field. */
export const BIRTH_DATE_EARLIEST_YEAR = 1900;

/** Jarak kalender dari tepi layar (design/04-components/05-overlays-feedback.md §5 Popover); di dalam sheet atau dialog, jarak bawah dihitung dari footer. */
const POPOVER_EDGE_PADDING = 16;

/**
 * Jarak tabrakan bawah kalender di dalam sheet atau dialog: dari tepi bawah layar sampai tepi atas footer tombolnya
 * (design/04-components/01-buttons-forms.md §9), sehingga kalender tidak menutupi "Simpan" dan "Kembali". Tanpa dialog atau tanpa
 * footer, jaraknya sama dengan sisi lain.
 */
function bottomCollisionPadding(trigger: HTMLElement | null): number {
    const footer = [
        ...(trigger
            ?.closest('[role="dialog"]')
            ?.querySelectorAll(
                '[data-slot="sheet-footer"], [data-slot="dialog-footer"], footer',
            ) ?? []),
    ].at(-1);

    if (footer === undefined) {
        return POPOVER_EDGE_PADDING;
    }

    return Math.max(
        POPOVER_EDGE_PADDING,
        window.innerHeight - footer.getBoundingClientRect().top,
    );
}

type DateFieldProps = {
    /** Id tombol = kunci galat form (`FocusFirstError` mencarinya lewat `document.getElementById`). */
    id: string;
    /** Isi label; boleh memuat penanda seperti "(opsional)". */
    label: ReactNode;
    /** Zona klinik atau cabang untuk "hari ini" dan tahun berjalan. */
    timeZone: string;
    /** Terkontrol: `Y-m-d`, `''` bila kosong. Bersama `onChange`. */
    value?: string;
    /** Tak terkontrol: nilai awal `Y-m-d`, dikirim lewat isian tersembunyi `name`. */
    defaultValue?: string;
    /** Dipanggil dengan `Y-m-d` atau `''` (Hapus tanggal) hanya bila nilai berubah. */
    onChange?: (value: string) => void;
    /** Bila ada, isian tersembunyi `name` menyertakan nilai ke `FormData`. */
    name?: string;
    /** Tampilkan "Hapus tanggal" bila ada nilai. */
    optional?: boolean;
    /** Batas `Y-m-d`; hari batas tetap bisa dipilih, nilai tersimpan di luar batas tetap tampil dan terkirim. */
    min?: string;
    max?: string;
    disabled?: boolean;
    /** Dropdown bulan dan tahun (tanggal lahir): `{ fromYear: BIRTH_DATE_EARLIEST_YEAR }`. */
    yearNavigation?: { fromYear: number };
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
    'data-test'?: string;
};

/**
 * Bulan yang dibuka pertama: bulan nilai; tanpa nilai bulan hari ini, digeser ke bulan `max` bila `max` sebelum hari ini
 * atau ke bulan `min` bila `min` sesudah hari ini.
 */
function openedMonth(
    value: string,
    today: string,
    min?: string,
    max?: string,
): string {
    if (value !== '') {
        return value;
    }

    if (max !== undefined && max < today) {
        return max;
    }

    if (min !== undefined && min > today) {
        return min;
    }

    return today;
}

/**
 * Isian tanggal formulir (design/04-components/01-buttons-forms.md §9): label, lalu tombol yang membuka popover berkalender.
 * Pemanggil membungkusnya bersama teks bantuan dan `InputError` dalam satu `grid gap-2`. Terkontrol (`value` + `onChange`)
 * atau tak terkontrol (`defaultValue` + `name`).
 */
export function DateField({
    id,
    label,
    timeZone,
    value,
    defaultValue = '',
    onChange,
    name,
    optional = false,
    min,
    max,
    disabled,
    yearNavigation,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
    'data-test': testId,
}: DateFieldProps) {
    const [open, setOpen] = useState(false);
    const [stored, setStored] = useState(defaultValue);
    const [bottomPadding, setBottomPadding] = useState(POPOVER_EDGE_PADDING);
    const content = useRef<HTMLDivElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const current = value ?? stored;
    const today = todayInZone(timeZone);

    /** Letak footer dibaca saat kalender dibuka: sheet dan dialog bisa berbeda tinggi tiap kali. */
    function changeOpen(next: boolean): void {
        if (next) {
            setBottomPadding(bottomCollisionPadding(trigger.current));
        }

        setOpen(next);
    }

    /** Layar berubah ukuran atau diputar saat kalender terbuka: batas bawah dihitung ulang, kalender tidak ditutup (bilah alamat ponsel juga memicu resize). */
    useEffect(() => {
        if (!open) {
            return;
        }

        const recalculate = () =>
            setBottomPadding(bottomCollisionPadding(trigger.current));

        window.addEventListener('resize', recalculate);

        return () => window.removeEventListener('resize', recalculate);
    }, [open]);

    function apply(next: string): void {
        setOpen(false);

        if (next === current) {
            return;
        }

        if (value === undefined) {
            setStored(next);
        }

        onChange?.(next);
    }

    /** Fokus awal di hari yang dapat difokus (terpilih, hari ini, atau tanggal 1), bukan tombol bulan sebelumnya. */
    function focusDay(event: Event): void {
        event.preventDefault();
        content.current
            ?.querySelector<HTMLElement>(
                '[data-slot="calendar"] button[tabindex="0"]',
            )
            ?.focus();
    }

    return (
        <>
            <Label id={`${id}-label`} htmlFor={id}>
                {label}
            </Label>
            <Popover open={open} onOpenChange={changeOpen}>
                <PopoverTrigger asChild>
                    <Button
                        ref={trigger}
                        id={id}
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        data-test={testId}
                        aria-labelledby={`${id}-label ${id}-value`}
                        aria-invalid={ariaInvalid}
                        aria-describedby={ariaDescribedBy}
                        className="w-full justify-start text-base font-normal md:text-sm"
                    >
                        <CalendarDays
                            aria-hidden
                            className="text-muted-foreground"
                        />
                        <span
                            id={`${id}-value`}
                            className={cn(
                                'truncate tabular-nums',
                                current === '' && 'text-muted-foreground',
                            )}
                        >
                            {current === ''
                                ? EMPTY_DATE_LABEL
                                : formatShortDate(current)}
                        </span>
                        <ChevronDown
                            aria-hidden
                            className="ml-auto opacity-50"
                        />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    ref={content}
                    align="start"
                    collisionPadding={{
                        top: POPOVER_EDGE_PADDING,
                        left: POPOVER_EDGE_PADDING,
                        right: POPOVER_EDGE_PADDING,
                        bottom: bottomPadding,
                    }}
                    onOpenAutoFocus={focusDay}
                    data-test={testId ? `${testId}-popover` : undefined}
                    className="max-h-(--radix-popover-content-available-height) w-auto max-w-(--radix-popover-content-available-width) overflow-y-auto p-0"
                >
                    <SingleDateCalendar
                        value={current === '' ? null : current}
                        onSelect={apply}
                        today={today}
                        min={min}
                        max={max}
                        defaultMonth={openedMonth(current, today, min, max)}
                        yearNavigation={yearNavigation}
                    />
                    {optional && current !== '' && (
                        <ClearDateButton onClear={() => apply('')} />
                    )}
                </PopoverContent>
            </Popover>
            {name && <input type="hidden" name={name} value={current} />}
        </>
    );
}
