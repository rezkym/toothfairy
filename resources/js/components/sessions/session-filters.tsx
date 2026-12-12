import { router, usePage } from '@inertiajs/react';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    readSort,
    sortQuery,
} from '@/components/data-table/data-table-query';
import type { Query } from '@/components/data-table/data-table-query';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import { DatePickerFilter } from '@/components/date-picker-filter';
import type { Errors } from '@/components/form-sheet';
import { branchOptions } from '@/components/sessions/session-options';
import type {
    SessionDoctor,
    SessionFilters as Filters,
} from '@/components/sessions/session-options';
import { index } from '@/routes/staff/sessions';

/** Kunci query filter halaman ini; dikosongkan tombol "Reset" `DataTableToolbar` bersama kata cari (tanggal kembali ke hari ini). */
export const SESSION_FILTER_KEYS = ['date', 'doctor_id', 'branch_id'];

/** Filter selain `q` (D-100): `date` selalu, `doctor_id`/`branch_id` hanya bila dipilih. */
function filterParams(filters: Filters): Record<string, string | number> {
    return {
        date: filters.date,
        ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
        ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
    };
}

/**
 * Urutan kolom (`sort`, `direction`; kosong = urutan bawaan, D-265) dan jumlah baris per halaman (`per_page`, bila dipilih)
 * yang berlaku menurut `query` URL.
 */
export function sortParams(query: Query): Query {
    const perPage = query[DEFAULT_QUERY_KEYS.perPage];

    return {
        ...sortQuery(
            {},
            DEFAULT_QUERY_KEYS,
            readSort(query, DEFAULT_QUERY_KEYS),
        ),
        ...(perPage !== undefined && { [DEFAULT_QUERY_KEYS.perPage]: perPage }),
    };
}

/** Urutan kolom dan jumlah baris yang sedang berlaku, agar terbawa saat filter berubah atau sheet disimpan. */
export function useSortParams(): Query {
    return sortParams(parseQuery(usePage().url));
}

/** URL daftar sesi untuk filter, kata kunci, dan urutan aktif (D-100, D-255, D-265). */
export function sessionsUrl(filters: Filters, sort: Query): string {
    return index({
        query: {
            ...filterParams(filters),
            ...(filters.q !== null && { q: filters.q }),
            ...sort,
        },
    }).url;
}

/** Kunjungan GET ke filter (D-102 butir 3/9): tanpa memindah scroll, mengganti entri riwayat. */
export function visitFilters(filters: Filters, sort: Query): void {
    router.get(
        sessionsUrl(filters, sort),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        },
    );
}

/**
 * Filter "Tanggal", "Dokter", "Cabang" (domains/03-schedule-sessions/ui.md §2, D-102 butir 3) untuk slot `filters` `DataTableToolbar`: label di
 * dalam pemicu ("Dokter: Semua"), langsung diterapkan saat berubah, tanpa tombol Terapkan. Tanggal = `DatePickerFilter`
 * wajib (Hari ini/Besok/kalender; selalu ada satu tanggal, tanpa "Hapus tanggal") menurut zona klinik. Opsi Cabang mengikuti
 * dokter terpilih; ganti dokter mengosongkan cabang yang tidak cocok. Urutan dan jumlah baris terbawa (`sort`).
 */
export function SessionFilters({
    filters,
    doctors,
    errors,
}: {
    filters: Filters;
    doctors: SessionDoctor[];
    errors: Errors;
}) {
    const { clinicTimezone } = usePage().props;
    const sort = useSortParams();
    const apply = (changes: Partial<Filters>) =>
        visitFilters({ ...filters, ...changes }, sort);
    const toId = (value: string | null) =>
        value === null ? null : Number(value);

    return (
        <>
            <DatePickerFilter
                id="filter-date"
                data-test="session-filter-date"
                label="Tanggal"
                value={filters.date}
                timeZone={clinicTimezone}
                required
                error={errors.date}
                onChange={(date) => date !== null && apply({ date })}
            />
            <DataTableFilterSelect
                id="filter-doctor"
                data-test="session-filter-doctor"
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
                data-test="session-filter-branch"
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
        </>
    );
}
