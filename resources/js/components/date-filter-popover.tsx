import { CalendarDays, Check, ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { DataTableFilterItem } from '@/components/data-table/data-table-toolbar';
import { filterTriggerLabel } from '@/components/data-table/data-table-text';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

export const ALL_DATES_LABEL = 'Semua tanggal';

export const CLEAR_DATE_LABEL = 'Hapus tanggal';

const PRESETS_LABEL = 'Pilihan cepat';

/** Satu pilihan cepat di kiri popover (tombol `aria-pressed`; yang aktif berlatar `--secondary`, tebal, dan mulai 768px bertanda centang). */
export type DatePresetItem = {
    label: string;
    active: boolean;
    disabled?: boolean;
    onSelect: () => void;
};

/**
 * Kerangka bersama `DateRangeFilter` dan `DatePickerFilter` (dipindah ke berkas sendiri, D-303): tombol berlabel di dalam ("Tanggal: 7 hari terakhir", ikon
 * kalender) membuka popover berisi pilihan cepat (kiri; di ponsel di atas) dan kalender (kanan). Esc menutup dan fokus
 * kembali ke tombol (Radix Popover). Galat server di bawah tombol (`aria-invalid`, `aria-describedby`).
 */
export function DateFilterPopover({
    id,
    label,
    valueText,
    open,
    onOpenChange,
    presets,
    calendar,
    footer,
    error,
    'data-test': testId,
}: {
    id: string;
    label: string;
    valueText: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    presets: DatePresetItem[];
    calendar: ReactNode;
    footer?: ReactNode;
    error?: string;
    'data-test'?: string;
}) {
    return (
        <DataTableFilterItem wide>
            <Popover open={open} onOpenChange={onOpenChange}>
                <PopoverTrigger asChild>
                    <Button
                        id={id}
                        type="button"
                        variant="outline"
                        data-test={testId}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={error ? `${id}-error` : undefined}
                        className="w-full justify-start text-base font-normal md:w-auto"
                    >
                        <CalendarDays
                            aria-hidden
                            className="text-muted-foreground"
                        />
                        <span className="truncate">
                            {filterTriggerLabel(label, valueText)}
                        </span>
                        <ChevronDown
                            aria-hidden
                            className="ml-auto opacity-50"
                        />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    align="start"
                    collisionPadding={16}
                    data-test={testId ? `${testId}-popover` : undefined}
                    className="max-h-(--radix-popover-content-available-height) w-auto max-w-(--radix-popover-content-available-width) overflow-y-auto p-0"
                >
                    <div className="flex flex-col md:flex-row">
                        <div
                            role="group"
                            aria-label={PRESETS_LABEL}
                            className="grid grid-cols-3 gap-1 border-b p-2 md:flex md:w-44 md:flex-col md:border-r md:border-b-0"
                        >
                            {presets.map((preset) => (
                                <Button
                                    key={preset.label}
                                    type="button"
                                    variant={
                                        preset.active ? 'secondary' : 'ghost'
                                    }
                                    aria-pressed={preset.active}
                                    disabled={preset.disabled}
                                    onClick={preset.onSelect}
                                    className={cn(
                                        'justify-center px-2 font-normal md:justify-start md:px-3',
                                        preset.active && 'font-semibold',
                                    )}
                                >
                                    <Check
                                        aria-hidden
                                        className={cn(
                                            'hidden md:block',
                                            !preset.active && 'md:invisible',
                                        )}
                                    />
                                    {preset.label}
                                </Button>
                            ))}
                        </div>
                        <div id={`${id}-calendar`} className="grid">
                            {calendar}
                            {footer}
                        </div>
                    </div>
                </PopoverContent>
            </Popover>
            <InputError id={`${id}-error`} message={error} />
        </DataTableFilterItem>
    );
}

/** Tombol "Hapus tanggal" di bawah kalender (filter tidak wajib). */
export function ClearDateButton({ onClear }: { onClear: () => void }) {
    return (
        <div className="flex justify-end border-t p-2">
            <Button
                type="button"
                variant="ghost"
                className="text-base md:text-sm"
                onClick={onClear}
            >
                {CLEAR_DATE_LABEL}
            </Button>
        </div>
    );
}
