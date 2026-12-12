import { router, usePage } from '@inertiajs/react';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import {
    DataTableFilterItem,
    DataTableToolbar,
} from '@/components/data-table/data-table-toolbar';
import { DateRangeFilter } from '@/components/date-range-filter';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { index } from '@/routes/staff/reports';

/** Batas rentang laporan (server menolak lebih dari 366 hari, D-209/D-210 b): dipakai `DateRangeFilter`. */
const REPORT_MAX_DAYS = 366;

/** Kunci query filter halaman ini; dikosongkan tombol "Reset" `DataTableToolbar` (kembali ke Periode Hari). */
const REPORT_FILTER_KEYS = [
    'period',
    'date_from',
    'date_to',
    'branch_id',
    'doctor_id',
    'status',
    'source',
];

export type ReportPeriod = 'day' | 'week' | 'month';

/** Prop `filters` = nilai terpakai (domains/10-reports-audit/backend.md §5.1, D-209). */
export type ReportFilterValues = {
    period: ReportPeriod;
    date_from: string;
    date_to: string;
    branch_id: number | null;
    doctor_id: number | null;
    status: string | null;
    source: string | null;
};

/** Prop `options` (domains/10-reports-audit/backend.md §5.1): label status/sumber dari server. */
export type ReportOptions = {
    branches: { id: number; name: string }[];
    doctors: { id: number; display_name: string }[];
    statuses: { value: string; label: string }[];
    sources: { value: string; label: string }[];
};

const PERIODS: { value: ReportPeriod; label: string }[] = [
    { value: 'day', label: 'Hari' },
    { value: 'week', label: 'Minggu' },
    { value: 'month', label: 'Bulan' },
];

/** Segmented control (design/04-components/01-buttons-forms.md §2): trek `muted`, pilihan aktif = warna tab aktif (pola tab pill design/03-layout-navigation-tab.md §Tab pil). */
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

/**
 * Bar atas laporan (domains/10-reports-audit/ui.md §2.1, D-210 a/b; tata letak "satu bar atas" 25 Nov 2026): Periode (Hari|Minggu|Bulan) +
 * satu tombol rentang tanggal (`DateRangeFilter`: pilihan cepat + kalender) + Cabang, Dokter, Status, Sumber (label di dalam
 * pemicu, "Cabang: Semua") + Reset, memakai `DataTableToolbar` yang sama dengan semua daftar tetapi tanpa kolom cari (laporan
 * bukan Data Table: tanpa baris bawah paginasi). Langsung diterapkan saat berubah, tanpa tombol Terapkan. Memilih Periode
 * mengirim `period` saja (server menghitung hari/minggu/bulan ini; tombol rentang lalu menampilkan rentang dari server
 * `filters.date_from`/`date_to`); memilih rentang atau pilihan cepat mengirim `date_from`/`date_to` tanpa `period` (D-210 b).
 * Galat validasi GET dari server tampil di bawah kontrol terkait; bar turun baris di layar sempit, tidak ada yang disembunyikan.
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
    const { clinicTimezone } = usePage().props;
    const apply = (changes: Partial<ReportFilterValues>) =>
        router.get(
            reportsUrl(filters, manualRange, changes),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const toId = (value: string | null) =>
        value === null ? null : Number(value);

    return (
        <DataTableToolbar
            url={index().url}
            data-test="report-filters"
            filterKeys={REPORT_FILTER_KEYS}
            filters={
                <>
                    <DataTableFilterItem wide>
                        <div className="flex items-center gap-2">
                            <p
                                id="report-period-label"
                                className="text-base font-medium md:text-sm"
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
                                className="flex-1 gap-1 rounded-full bg-muted md:flex-none"
                                {...errorProps(
                                    { 'report-period': errors.period },
                                    'report-period',
                                )}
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
                        </div>
                        <InputError
                            id="report-period-error"
                            message={errors.period}
                        />
                    </DataTableFilterItem>

                    <DateRangeFilter
                        id="report-date"
                        data-test="report-filter-date"
                        label="Tanggal"
                        timeZone={clinicTimezone}
                        maxDays={REPORT_MAX_DAYS}
                        required
                        value={{
                            from: filters.date_from,
                            to: filters.date_to,
                        }}
                        error={errors.date_from ?? errors.date_to}
                        onChange={(range) =>
                            range !== null &&
                            apply({
                                date_from: range.from,
                                date_to: range.to,
                            })
                        }
                    />

                    {/* D-302: di bawah 768px tiap filter pilihan selebar penuh (satu per baris) agar "Label: Semua" tidak
                        terpotong; mulai 768px wadah ini `contents` sehingga tata letak bar atas tidak berubah. */}
                    <div className="grid basis-full gap-3 md:contents">
                        <DataTableFilterSelect
                            id="report-branch"
                            data-test="report-filter-branch"
                            label="Cabang"
                            allLabel="Semua cabang"
                            value={
                                filters.branch_id === null
                                    ? null
                                    : String(filters.branch_id)
                            }
                            options={options.branches.map((branch) => ({
                                value: String(branch.id),
                                label: branch.name,
                            }))}
                            error={errors.branch_id}
                            onChange={(value) =>
                                apply({ branch_id: toId(value) })
                            }
                        />
                        <DataTableFilterSelect
                            id="report-doctor"
                            data-test="report-filter-doctor"
                            label="Dokter"
                            allLabel="Semua dokter"
                            value={
                                filters.doctor_id === null
                                    ? null
                                    : String(filters.doctor_id)
                            }
                            options={options.doctors.map((doctor) => ({
                                value: String(doctor.id),
                                label: doctor.display_name,
                            }))}
                            error={errors.doctor_id}
                            onChange={(value) =>
                                apply({ doctor_id: toId(value) })
                            }
                        />
                        <DataTableFilterSelect
                            id="report-status"
                            data-test="report-filter-status"
                            label="Status"
                            allLabel="Semua status"
                            value={filters.status}
                            options={options.statuses}
                            error={errors.status}
                            onChange={(value) => apply({ status: value })}
                        />
                        <DataTableFilterSelect
                            id="report-source"
                            data-test="report-filter-source"
                            label="Sumber"
                            allLabel="Semua sumber"
                            value={filters.source}
                            options={options.sources}
                            error={errors.source}
                            onChange={(value) => apply({ source: value })}
                        />
                    </div>
                </>
            }
        />
    );
}
