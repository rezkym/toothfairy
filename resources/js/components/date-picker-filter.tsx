import { useState } from 'react';
import { id as indonesian } from 'react-day-picker/locale';
import {
    ALL_DATES_LABEL,
    ClearDateButton,
    DateFilterPopover,
} from '@/components/date-filter-popover';
import { Calendar } from '@/components/ui/calendar';
import {
    addCalendarDays,
    calendarDateToLocal,
    formatShortDate,
    localToCalendarDate,
    todayInZone,
} from '@/lib/format-date';

/** Pilihan cepat satu tanggal (keputusan user 25 Nov 2026): Hari ini dan Besok menurut zona klinik. */
const DATE_PRESETS = [
    { label: 'Hari ini', offset: 0 },
    { label: 'Besok', offset: 1 },
] as const;

type DatePickerFilterProps = {
    id: string;
    /** Label di dalam tombol, mis. "Tanggal" → "Tanggal: Hari ini". */
    label: string;
    /** Tanggal kalender `Y-m-d` yang berlaku (dari props/URL); `null` = semua tanggal (hanya bila tidak `required`). */
    value: string | null;
    /** Dipanggil saat pilihan cepat atau tanggal dipilih, atau `null` lewat "Hapus tanggal". */
    onChange: (value: string | null) => void;
    /** Zona klinik (shared prop `clinicTimezone`) untuk "Hari ini"/"Besok". */
    timeZone: string;
    /** Wajib ada tanggal (Sesi): tanpa "Hapus tanggal". Tidak wajib (Persetujuan): "Semua tanggal" + "Hapus tanggal". */
    required?: boolean;
    error?: string;
    'data-test'?: string;
};

/**
 * Filter satu tanggal bar atas: kerangka dan kalender yang sama dengan `DateRangeFilter`, mode `single`, pilihan cepat
 * "Hari ini"/"Besok". Memilih langsung berlaku dan menutup popover; tombol berisi nama pilihan cepat atau tanggal ringkas
 * ("12 Nov 2026").
 */
export function DatePickerFilter({
    id,
    label,
    value,
    onChange,
    timeZone,
    required = false,
    error,
    'data-test': testId,
}: DatePickerFilterProps) {
    const [open, setOpen] = useState(false);
    const today = todayInZone(timeZone);
    const presets = DATE_PRESETS.map((preset) => ({
        label: preset.label,
        date: addCalendarDays(today, preset.offset),
    }));
    const preset = presets.find((item) => item.date === value);

    function apply(next: string | null): void {
        setOpen(false);

        if (next !== value) {
            onChange(next);
        }
    }

    return (
        <DateFilterPopover
            id={id}
            label={label}
            data-test={testId}
            error={error}
            open={open}
            onOpenChange={setOpen}
            valueText={
                value === null
                    ? ALL_DATES_LABEL
                    : (preset?.label ?? formatShortDate(value))
            }
            presets={presets.map((item) => ({
                label: item.label,
                active: item === preset,
                onSelect: () => apply(item.date),
            }))}
            calendar={
                <Calendar
                    mode="single"
                    selected={
                        value === null ? undefined : calendarDateToLocal(value)
                    }
                    onSelect={(_, day) => apply(localToCalendarDate(day))}
                    defaultMonth={calendarDateToLocal(value ?? today)}
                    today={calendarDateToLocal(today)}
                    locale={indonesian}
                    weekStartsOn={1}
                />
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
