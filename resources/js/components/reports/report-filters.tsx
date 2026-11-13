import { router } from '@inertiajs/react';
import { CONTROL_SIZE, errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/reports';

export type ReportPeriod = 'day' | 'week' | 'month';

/** Prop `filters` = nilai terpakai (03-system-design §10, D-209). */
export type ReportFilterValues = {
    period: ReportPeriod;
    date_from: string;
    date_to: string;
    branch_id: number | null;
    doctor_id: number | null;
    status: string | null;
    source: string | null;
};

/** Prop `options` (03-system-design §10): label status/sumber dari server. */
export type ReportOptions = {
    branches: { id: number; name: string }[];
    doctors: { id: number; display_name: string }[];
    statuses: { value: string; label: string }[];
    sources: { value: string; label: string }[];
};

const ALL = 'all';

const PERIODS: { value: ReportPeriod; label: string }[] = [
    { value: 'day', label: 'Hari' },
    { value: 'week', label: 'Minggu' },
    { value: 'month', label: 'Bulan' },
];

/** Segmented control (design/04 §12): trek `muted`, pilihan aktif = warna tab aktif (pola tab pill design/03 §7). */
const SEGMENT =
    'h-11 flex-1 rounded-full px-3 text-sm first:rounded-full last:rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

/** Rentang manual = URL halaman memuat `date_from`; segmented lalu tampil tanpa pilihan (D-210 b). */
export function isManualRange(url: string): boolean {
    return new URL(url, 'http://localhost').searchParams.has('date_from');
}

/**
 * Query filter laporan: mode rentang mengirim `date_from`/`date_to` tanpa `period`, mode periode mengirim `period` saja;
 * nilai null ("Semua …") tidak dikirim. Dipakai URL halaman (`reportsUrl`) dan tautan ekspor (D-211, D-212 b).
 */
export function reportQuery(
    filters: ReportFilterValues,
    useRange: boolean,
): Record<string, string | number> {
    return {
        ...(useRange
            ? { date_from: filters.date_from, date_to: filters.date_to }
            : { period: filters.period }),
        ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
        ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
        ...(filters.status !== null && { status: filters.status }),
        ...(filters.source !== null && { source: filters.source }),
    };
}

/**
 * URL laporan untuk perubahan filter (D-210 b): memilih periode mengirim `period` saja (server menghitung hari/minggu/
 * bulan ini), mengubah tanggal mengirim pasangan `date_from`/`date_to` tanpa `period`; perubahan lain mempertahankan
 * mode yang sedang dipakai. Nilai null ("Semua …") tidak dikirim.
 */
export function reportsUrl(
    filters: ReportFilterValues,
    manualRange: boolean,
    changes: Partial<ReportFilterValues>,
): string {
    const useRange =
        !('period' in changes) &&
        (manualRange || 'date_from' in changes || 'date_to' in changes);

    return index({
        query: reportQuery({ ...filters, ...changes }, useRange),
    }).url;
}

/** Tanggal `type=date` lengkap (`Y-m-d`) sebelum dikirim. */
function isCompleteDate(value: string): boolean {
    return /^\d{4}-\d{2}-\d{2}$/.test(value);
}

/**
 * Bar filter laporan (design/06 §4, D-210 a/b): Periode (Hari|Minggu|Bulan) · Tanggal mulai · Tanggal akhir · Cabang ·
 * Dokter · Status · Sumber. Langsung diterapkan saat berubah (pola filter sesi D-102), tanpa tombol Terapkan/Atur ulang.
 * Keputusan USER (D-210): satu baris ≥1536px; 768–1535px dua baris (Periode + dua tanggal / empat pilihan sama lebar);
 * ponsel periode penuh lebar lalu grid dua kolom. Teks isian 16px tidak dipotong. Galat validasi GET dari
 * server tampil di bawah field terkait.
 */
export function ReportFilters({
    filters,
    manualRange,
    options,
    errors,
}: {
    filters: ReportFilterValues;
    manualRange: boolean;
    options: ReportOptions;
    errors: Errors;
}) {
    const apply = (changes: Partial<ReportFilterValues>) =>
        router.get(
            reportsUrl(filters, manualRange, changes),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const fieldErrors: Errors = {
        'report-period': errors.period,
        'report-date-from': errors.date_from,
        'report-date-to': errors.date_to,
        'report-branch': errors.branch_id,
        'report-doctor': errors.doctor_id,
        'report-status': errors.status,
        'report-source': errors.source,
    };
    const changeDate = (key: 'date_from' | 'date_to', value: string) => {
        if (isCompleteDate(value) && value !== filters[key]) {
            apply({ [key]: value });
        }
    };

    return (
        <div
            data-test="report-filters"
            className="grid grid-cols-2 items-end gap-3 md:grid-cols-4 md:gap-x-2 2xl:flex 2xl:gap-2"
        >
            <div className="col-span-2 grid gap-2 2xl:flex-none">
                <p
                    id="report-period-label"
                    className="text-sm leading-none font-medium"
                >
                    Periode
                </p>
                <ToggleGroup
                    type="single"
                    data-test="report-period"
                    aria-labelledby="report-period-label"
                    value={manualRange ? '' : filters.period}
                    onValueChange={(value) => {
                        const period = PERIODS.find(
                            (item) => item.value === value,
                        );

                        if (period !== undefined) {
                            apply({ period: period.value });
                        }
                    }}
                    className="gap-1 rounded-full bg-muted"
                    {...errorProps(fieldErrors, 'report-period')}
                >
                    {PERIODS.map((period) => (
                        <ToggleGroupItem
                            key={period.value}
                            value={period.value}
                            className={SEGMENT}
                        >
                            {period.label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <InputError id="report-period-error" message={errors.period} />
            </div>

            <DateField
                id="report-date-from"
                label="Tanggal mulai"
                value={filters.date_from}
                error={errors.date_from}
                errors={fieldErrors}
                onChange={(value) => changeDate('date_from', value)}
            />
            <DateField
                id="report-date-to"
                label="Tanggal akhir"
                value={filters.date_to}
                error={errors.date_to}
                errors={fieldErrors}
                onChange={(value) => changeDate('date_to', value)}
            />

            <FilterSelect
                id="report-branch"
                label="Cabang"
                allLabel="Semua cabang"
                value={filters.branch_id}
                items={options.branches.map((branch) => ({
                    value: String(branch.id),
                    label: branch.name,
                }))}
                error={errors.branch_id}
                errors={fieldErrors}
                onChange={(value) =>
                    apply({ branch_id: value === null ? null : Number(value) })
                }
            />
            <FilterSelect
                id="report-doctor"
                label="Dokter"
                allLabel="Semua dokter"
                value={filters.doctor_id}
                items={options.doctors.map((doctor) => ({
                    value: String(doctor.id),
                    label: doctor.display_name,
                }))}
                error={errors.doctor_id}
                errors={fieldErrors}
                onChange={(value) =>
                    apply({ doctor_id: value === null ? null : Number(value) })
                }
            />
            <FilterSelect
                id="report-status"
                label="Status"
                allLabel="Semua status"
                value={filters.status}
                items={options.statuses}
                error={errors.status}
                errors={fieldErrors}
                onChange={(value) => apply({ status: value })}
            />
            <FilterSelect
                id="report-source"
                label="Sumber"
                allLabel="Semua sumber"
                value={filters.source}
                items={options.sources}
                error={errors.source}
                errors={fieldErrors}
                onChange={(value) => apply({ source: value })}
            />
        </div>
    );
}

/** Kolom bar filter ≥1536px (D-210 a, keputusan USER): tanggal lebar tetap, pilihan berbagi sisa lebar baris. */
const FIELD = 'grid min-w-0 gap-2';

function DateField({
    id,
    label,
    value,
    error,
    errors,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    error?: string;
    errors: Errors;
    onChange: (value: string) => void;
}) {
    return (
        <div className={cn(FIELD, '2xl:w-36 2xl:flex-none')}>
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                type="date"
                defaultValue={value}
                key={value}
                className={cn(CONTROL_SIZE, 'bg-card tabular-nums')}
                onChange={(event) => onChange(event.target.value)}
                {...errorProps(errors, id)}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

function FilterSelect({
    id,
    label,
    allLabel,
    value,
    items,
    error,
    errors,
    onChange,
}: {
    id: string;
    label: string;
    allLabel: string;
    value: number | string | null;
    items: { value: string; label: string }[];
    error?: string;
    errors: Errors;
    onChange: (value: string | null) => void;
}) {
    return (
        <div className={cn(FIELD, '2xl:flex-1')}>
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value === null ? ALL : String(value)}
                onValueChange={(next) => onChange(next === ALL ? null : next)}
            >
                <SelectTrigger
                    id={id}
                    className={cn(SELECT_TRIGGER, 'min-w-0')}
                    {...errorProps(errors, id)}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL} className={SELECT_ITEM}>
                        {allLabel}
                    </SelectItem>
                    {items.map((item) => (
                        <SelectItem
                            key={item.value}
                            value={item.value}
                            className={SELECT_ITEM}
                        >
                            {item.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
