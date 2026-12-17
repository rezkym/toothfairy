import {
    ALL_FILTER_VALUE,
    filterTriggerLabel,
} from '@/components/data-table/data-table-text';
import { DataTableFilterItem } from '@/components/data-table/data-table-toolbar';
import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

/** Radix Select tidak menerima nilai kosong: pilihan "Semua …" memakai sentinel yang menjadi `null` (parameter dibuang). */
const ALL = 'all';

/**
 * Radix mengembalikan fokus ke pemicu lewat timer sesudah daftar pilihan dilepas. Bila pengguna sudah memindahkan fokus
 * ke kontrol lain (mis. membuka kalender filter Tanggal), fokus itu tidak direbut: kalau tidak, popover tertutup sendiri.
 * Daftar sudah lepas saat timer jalan, jadi `body` berarti tidak ada kontrol lain yang diberi fokus dan pemulihan tetap
 * berlaku (keyboard dan mouse).
 */
function keepFocusMovedByUser(event: Event): void {
    if (document.activeElement !== document.body) {
        event.preventDefault();
    }
}

export type FilterOption = { value: string; label: string };

type DataTableFilterSelectProps = {
    id: string;
    /** Label di dalam pemicu, mis. "Jenis log" → "Jenis log: Semua"; juga nama aksesibel bersama nilainya. */
    label: string;
    /** Nilai yang berlaku (dari props/URL); `null` = semua. */
    value: string | null;
    /** Pilihan pertama di daftar, mis. "Semua jenis log"; di pemicu tampil "Semua". */
    allLabel: string;
    options: FilterOption[];
    /** Dipanggil saat pilihan berubah; `null` = "Semua" (parameter dibuang). */
    onChange: (value: string | null) => void;
    /** Galat validasi server untuk parameter ini. */
    error?: string;
    'data-test'?: string;
};

/**
 * Filter pilihan bar atas Data Table dengan label di dalam pemicu ("Jenis log: Semua"), dipasang di slot `filters`
 * `DataTableToolbar`. Nama aksesibel = `label` (`aria-label`; peran combobox
 * tidak mengambil nama dari isi), nilai dibacakan dari isi pemicu; galat server di bawahnya (`aria-invalid`,
 * `aria-describedby`, design/04-components/01-buttons-forms.md §5). Tinggi 44px di ponsel, 40px mulai 768px; teks 16px (`SELECT_TRIGGER`).
 */
export function DataTableFilterSelect({
    id,
    label,
    value,
    allLabel,
    options,
    onChange,
    error,
    'data-test': testId,
}: DataTableFilterSelectProps) {
    const current = options.find((option) => option.value === value);

    return (
        <DataTableFilterItem>
            <Select
                value={current ? current.value : ALL}
                onValueChange={(next) => onChange(next === ALL ? null : next)}
            >
                <SelectTrigger
                    id={id}
                    data-test={testId}
                    aria-label={label}
                    className={cn(
                        SELECT_TRIGGER,
                        'min-w-0 md:w-auto md:max-w-72',
                    )}
                    {...errorProps({ [id]: error }, id)}
                >
                    <SelectValue>
                        {filterTriggerLabel(
                            label,
                            current ? current.label : ALL_FILTER_VALUE,
                        )}
                    </SelectValue>
                </SelectTrigger>
                <SelectContent onCloseAutoFocus={keepFocusMovedByUser}>
                    <SelectItem value={ALL} className={SELECT_ITEM}>
                        {allLabel}
                    </SelectItem>
                    {options.map((option) => (
                        <SelectItem
                            key={option.value}
                            value={option.value}
                            className={SELECT_ITEM}
                        >
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError id={`${id}-error`} message={error} />
        </DataTableFilterItem>
    );
}
