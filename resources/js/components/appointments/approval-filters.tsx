import { router, usePage } from '@inertiajs/react';
import { approvalsUrl } from '@/components/appointments/approval-options';
import type { ApprovalFilters as Filters } from '@/components/appointments/approval-options';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    readSort,
} from '@/components/data-table/data-table-query';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import { DatePickerFilter } from '@/components/date-picker-filter';
import type { Errors } from '@/components/form-sheet';
import { branchOptions } from '@/components/sessions/session-options';
import type { SessionDoctor } from '@/components/sessions/session-options';

/** Kunci query filter halaman ini; dikosongkan tombol "Reset" `DataTableToolbar` bersama kata cari. */
export const APPROVAL_FILTER_KEYS = ['doctor_id', 'branch_id', 'date'];

/**
 * Kunjungan GET ke filter (pola D-102 butir 3): tanpa memindah scroll, mengganti entri riwayat. Jumlah baris per halaman
 * (`per_page`) yang sedang berlaku ikut terbawa (seperti halaman Sesi dan Audit log).
 */
function visitFilters(
    filters: Filters,
    sort: ActiveSort | null,
    perPage: string | undefined,
): void {
    router.get(
        approvalsUrl(filters, sort),
        perPage === undefined ? {} : { [DEFAULT_QUERY_KEYS.perPage]: perPage },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

/**
 * Filter "Dokter", "Cabang", "Tanggal" halaman persetujuan (domains/04-booking/ui.md §2.5, D-122 butir 3) untuk slot `filters`
 * `DataTableToolbar`: label di dalam pemicu ("Dokter: Semua"), langsung diterapkan, memakai ulang `branchOptions` sesi.
 * Tanggal = `DatePickerFilter` tidak wajib (Hari ini/Besok/kalender; kosong = semua tanggal, D-121) menurut zona klinik.
 */
export function ApprovalFilters({
    filters,
    doctors,
    errors,
}: {
    filters: Filters;
    doctors: SessionDoctor[];
    errors: Errors;
}) {
    const { url, props } = usePage();
    // Urutan dan jumlah baris pilihan pengguna dibaca dari URL dan ikut terbawa (D-265), seperti `q`.
    const query = parseQuery(url);
    const sort = readSort(query, DEFAULT_QUERY_KEYS);
    const perPage = query[DEFAULT_QUERY_KEYS.perPage];
    const apply = (changes: Partial<Filters>) =>
        // URL baru tanpa `page`: ganti filter kembali ke halaman pertama.
        visitFilters({ ...filters, ...changes }, sort, perPage);
    const toId = (value: string | null) =>
        value === null ? null : Number(value);

    return (
        <>
            <DataTableFilterSelect
                id="filter-doctor"
                data-test="approval-filter-doctor"
                label="Dokter"
                allLabel="Semua dokter"
                value={
                    filters.doctor_id === null
                        ? null
                        : String(filters.doctor_id)
                }
                options={doctors.map((doctor) => ({
                    value: String(doctor.id),
                    label: doctor.display_name,
                }))}
                error={errors.doctor_id}
                onChange={(value) => {
                    const doctorId = toId(value);
                    const keepsBranch = branchOptions(doctors, doctorId).some(
                        (branch) => branch.id === filters.branch_id,
                    );

                    apply({
                        doctor_id: doctorId,
                        branch_id: keepsBranch ? filters.branch_id : null,
                    });
                }}
            />
            <DataTableFilterSelect
                id="filter-branch"
                data-test="approval-filter-branch"
                label="Cabang"
                allLabel="Semua cabang"
                value={
                    filters.branch_id === null
                        ? null
                        : String(filters.branch_id)
                }
                options={branchOptions(doctors, filters.doctor_id).map(
                    (branch) => ({
                        value: String(branch.id),
                        label: branch.name,
                    }),
                )}
                error={errors.branch_id}
                onChange={(value) => apply({ branch_id: toId(value) })}
            />
            <DatePickerFilter
                id="filter-date"
                data-test="approval-filter-date"
                label="Tanggal"
                value={filters.date}
                timeZone={props.clinicTimezone}
                error={errors.date}
                onChange={(date) => apply({ date })}
            />
        </>
    );
}
