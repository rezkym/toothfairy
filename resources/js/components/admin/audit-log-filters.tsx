import { router, usePage } from '@inertiajs/react';
import { auditLogUrl } from '@/components/admin/audit-log-options';
import type {
    AuditLogFilterValues,
    AuditLogOption,
} from '@/components/admin/audit-log-options';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import { DateRangeFilter } from '@/components/date-range-filter';
import type { Errors } from '@/components/form-sheet';

/** Kunci query kolom cari "Pengguna" (filter pelaku, D-218; bukan `q`). */
export const AUDIT_LOG_SEARCH_KEY = 'causer';

/** Kunci query filter pilihan halaman ini; dikosongkan tombol "Reset" `DataTableToolbar` bersama kolom Pengguna. */
export const AUDIT_LOG_FILTER_KEYS = ['log_name', 'date_from', 'date_to'];

/**
 * Filter pilihan `admin/audit-log` (domains/10-reports-audit/ui.md §2.2, D-219 a) untuk slot `filters` `DataTableToolbar`, tanpa tombol
 * "Cari"/"Terapkan": "Jenis log" (label di dalam pemicu, "Jenis log: Semua") dan rentang tanggal satu tombol
 * (`DateRangeFilter`: pilihan cepat + kalender, zona klinik) langsung berlaku saat berubah. Rentang dikirim sebagai pasangan
 * `date_from`/`date_to` (server mewajibkan keduanya, D-218); "Hapus tanggal" membuang keduanya. Semua perubahan kembali ke
 * halaman 1; kata di kolom Pengguna yang berlaku, urutan kolom, dan jumlah baris ikut terbawa. Galat validasi GET dari
 * server (mis. tanggal akhir sebelum tanggal mulai) tampil di bawah kontrol terkait.
 */
export function AuditLogFilters({
    filters,
    logNames,
    errors,
    sort = null,
    perPage = null,
}: {
    filters: AuditLogFilterValues;
    logNames: AuditLogOption[];
    errors: Errors;
    /** Urutan kolom yang berlaku (dari URL); ikut terbawa saat filter diganti. */
    sort?: ActiveSort | null;
    /** Jumlah baris per halaman yang berlaku (dari URL); ikut terbawa saat filter diganti. */
    perPage?: string | null;
}) {
    const { clinicTimezone } = usePage().props;

    function apply(next: AuditLogFilterValues): void {
        router.get(
            auditLogUrl(next, sort, perPage),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    return (
        <>
            <DataTableFilterSelect
                id="audit-log-name"
                data-test="audit-log-filter-name"
                label="Jenis log"
                allLabel="Semua jenis log"
                value={filters.log_name}
                options={logNames}
                error={errors.log_name}
                onChange={(logName) => apply({ ...filters, log_name: logName })}
            />
            <DateRangeFilter
                id="audit-log-date"
                data-test="audit-log-filter-date"
                label="Tanggal"
                timeZone={clinicTimezone}
                value={
                    filters.date_from !== null && filters.date_to !== null
                        ? { from: filters.date_from, to: filters.date_to }
                        : null
                }
                error={errors.date_from ?? errors.date_to}
                onChange={(range) =>
                    apply({
                        ...filters,
                        date_from: range?.from ?? null,
                        date_to: range?.to ?? null,
                    })
                }
            />
        </>
    );
}
