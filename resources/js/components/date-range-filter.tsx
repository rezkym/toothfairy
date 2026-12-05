import { useState } from 'react';
import type { DateRange } from 'react-day-picker';
import { id as indonesian } from 'react-day-picker/locale';
import {
    ALL_DATES_LABEL,
    ClearDateButton,
    DateFilterPopover,
} from '@/components/date-filter-popover';
import { Calendar } from '@/components/ui/calendar';
import { useIsPhone } from '@/hooks/use-is-phone';
import {
    addCalendarDays,
    calendarDateToLocal,
    formatCalendarRange,
    localToCalendarDate,
    todayInZone,
} from '@/lib/format-date';

const CUSTOM_LABEL = 'Kustom';

const PICK_END_HINT =
    'Pilih tanggal akhir, atau klik tanggal yang sama untuk satu hari.';

/** Rentang tanggal kalender `Y-m-d` (zona klinik), mis. `date_from`/`date_to` di URL. */
export type DateRangeValue = { from: string; to: string };

/** Pilihan cepat "N hari terakhir" = hari ini − (N−1) … hari ini (keputusan user 25 Nov 2026). */
const RANGE_PRESETS = [
    { label: 'Hari ini', days: 1 },
    { label: '7 hari terakhir', days: 7 },
    { label: '14 hari terakhir', days: 14 },
    { label: '30 hari terakhir', days: 30 },
    { label: '90 hari terakhir', days: 90 },
] as const;

type RangePreset = (typeof RANGE_PRESETS)[number];

function presetRange(preset: RangePreset, today: string): DateRangeValue {
    return { from: addCalendarDays(today, 1 - preset.days), to: today };
}

/** Pilihan cepat yang sama persis dengan rentang (dibandingkan dengan "hari ini" klinik), agar label tetap dikenali setelah muat ulang. */
function matchPreset(
    value: DateRangeValue | null,
    today: string,
): RangePreset | undefined {
    return RANGE_PRESETS.find((preset) => {
        const range = presetRange(preset, today);

        return value?.from === range.from && value.to === range.to;
    });
}

/** Isi terpilih kalender: tanggal pertama yang baru diklik, atau rentang yang berlaku. */
function calendarSelection(
    start: string | null,
    value: DateRangeValue | null,
): DateRange | undefined {
    if (start !== null) {
        return { from: calendarDateToLocal(start), to: undefined };
    }

    return value
        ? {
              from: calendarDateToLocal(value.from),
              to: calendarDateToLocal(value.to),
          }
        : undefined;
}

/** Fokus ke hari yang dapat difokus di kalender popover (tombol "Kustom"); navigasi panah/Enter bawaan react-day-picker. */
function focusCalendar(id: string): void {
    document
        .querySelector<HTMLElement>(
            `#${CSS.escape(`${id}-calendar`)} [data-slot="calendar"] button[tabindex="0"]`,
        )
        ?.focus();
}

type DateRangeFilterProps = {
    id: string;
    /** Label di dalam tombol, mis. "Tanggal" → "Tanggal: 7 hari terakhir". */
    label: string;
    /** Rentang yang berlaku (dari props/URL); `null` = semua tanggal. */
    value: DateRangeValue | null;
    /** Dipanggil saat pilihan cepat atau rentang lengkap dipilih, atau `null` lewat "Hapus tanggal". */
    onChange: (value: DateRangeValue | null) => void;
    /** Zona klinik (shared prop `clinicTimezone`) untuk "hari ini" dan pilihan cepat. */
    timeZone: string;
    /** Batas jumlah hari rentang (termasuk kedua ujung); pilihan cepat yang melebihi dinonaktifkan, kalender membatasi pilihan. */
    maxDays?: number;
    /** Rentang selalu ada (Laporan: server selalu memakai satu rentang): tanpa "Hapus tanggal". Tanpa prop: bisa dikosongkan. */
    required?: boolean;
    /** Galat server, mis. `errors.date_from ?? errors.date_to`. */
    error?: string;
    'data-test'?: string;
};

/**
 * Filter rentang tanggal bar atas (keputusan user 25 Nov 2026): satu tombol, popover berisi pilihan cepat (Hari ini, 7, 14,
 * 30, 90 hari terakhir, Kustom) dan kalender `range` (dua bulan mulai 768px, satu di ponsel; Senin di awal pekan; locale
 * Indonesia). Pilihan cepat dan rentang lengkap langsung berlaku dan menutup popover: klik X lalu Y = X–Y, klik tanggal
 * yang sama dua kali = satu hari; keduanya menjadi "Kustom" dan tombol berisi rentangnya ("1 Nov – 12 Nov 2026"). "Hari
 * ini" menurut zona klinik.
 */
export function DateRangeFilter({
    id,
    label,
    value,
    onChange,
    timeZone,
    maxDays,
    required = false,
    error,
    'data-test': testId,
}: DateRangeFilterProps) {
    const isPhone = useIsPhone();
    const [open, setOpen] = useState(false);
    // Tanggal pertama yang sudah diklik; rentang berlaku setelah tanggal kedua.
    const [start, setStart] = useState<string | null>(null);
    const [customMode, setCustomMode] = useState(false);
    const today = todayInZone(timeZone);
    const preset = matchPreset(value, today);
    const isCustom =
        start !== null || customMode || (value !== null && !preset);

    function changeOpen(next: boolean): void {
        setOpen(next);
        setStart(null);
        setCustomMode(false);
    }

    function apply(next: DateRangeValue | null): void {
        changeOpen(false);

        if (next?.from !== value?.from || next?.to !== value?.to) {
            onChange(next);
        }
    }

    function pick(day: Date): void {
        const date = localToCalendarDate(day);

        if (start === null) {
            setStart(date);

            return;
        }

        apply(
            date < start
                ? { from: date, to: start }
                : { from: start, to: date },
        );
    }

    const anchor = start ?? value?.to ?? today;
    const limit =
        start !== null && maxDays !== undefined
            ? [
                  {
                      before: calendarDateToLocal(
                          addCalendarDays(start, 1 - maxDays),
                      ),
                  },
                  {
                      after: calendarDateToLocal(
                          addCalendarDays(start, maxDays - 1),
                      ),
                  },
              ]
            : undefined;

    return (
        <DateFilterPopover
            id={id}
            label={label}
            data-test={testId}
            error={error}
            open={open}
            onOpenChange={changeOpen}
            valueText={
                value === null
                    ? ALL_DATES_LABEL
                    : (preset?.label ??
                      formatCalendarRange(value.from, value.to))
            }
            presets={[
                ...RANGE_PRESETS.map((item) => ({
                    label: item.label,
                    active: !isCustom && preset === item,
                    disabled: maxDays !== undefined && item.days > maxDays,
                    onSelect: () => apply(presetRange(item, today)),
                })),
                {
                    label: CUSTOM_LABEL,
                    active: isCustom,
                    onSelect: () => {
                        setCustomMode(true);
                        focusCalendar(id);
                    },
                },
            ]}
            calendar={
                <>
                    <Calendar
                        mode="range"
                        selected={calendarSelection(start, value)}
                        onSelect={(_, day) => pick(day)}
                        numberOfMonths={isPhone ? 1 : 2}
                        defaultMonth={calendarDateToLocal(
                            isPhone
                                ? anchor
                                : addCalendarDays(
                                      anchor.slice(0, 8) + '01',
                                      -1,
                                  ),
                        )}
                        today={calendarDateToLocal(today)}
                        locale={indonesian}
                        weekStartsOn={1}
                        disabled={limit}
                    />
                    <p
                        aria-live="polite"
                        className="max-w-72 px-3 pb-2 text-sm text-muted-foreground"
                    >
                        {start !== null ? PICK_END_HINT : ''}
                    </p>
                </>
            }
            footer={
                !required &&
                value !== null && (
                    <ClearDateButton onClear={() => apply(null)} />
                )
            }
        />
    );
}
