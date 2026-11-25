import { router, usePage } from '@inertiajs/react';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    readSort,
    sortQuery,
} from '@/components/data-table/data-table-query';
import type { Query } from '@/components/data-table/data-table-query';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import {
    branchOptions,
    isCompleteDate,
} from '@/components/sessions/session-options';
import type {
    SessionDoctor,
    SessionFilters as Filters,
} from '@/components/sessions/session-options';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/staff/sessions';

const ALL = 'all';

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
 * Filter "Tanggal", "Dokter", "Cabang" (design/06 §4, D-102 butir 3): langsung diterapkan saat berubah, tanpa
 * tombol Terapkan. Opsi Cabang mengikuti dokter terpilih; ganti dokter mengosongkan cabang yang tidak cocok.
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
    const branches = branchOptions(doctors, filters.doctor_id);
    const sort = useSortParams();
    const apply = (changes: Partial<Filters>) =>
        visitFilters({ ...filters, ...changes }, sort);

    return (
        <div data-test="session-filters" className="grid gap-4 md:grid-cols-3">
            <div className="grid gap-2">
                <Label htmlFor="filter-date">Tanggal</Label>
                <Input
                    id="filter-date"
                    type="date"
                    defaultValue={filters.date}
                    key={filters.date}
                    className="bg-card tabular-nums"
                    onChange={(event) => {
                        const date = event.target.value;

                        if (isCompleteDate(date) && date !== filters.date) {
                            apply({ date });
                        }
                    }}
                    {...errorProps(
                        { 'filter-date': errors.date },
                        'filter-date',
                    )}
                />
                <InputError id="filter-date-error" message={errors.date} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="filter-doctor">Dokter</Label>
                <Select
                    value={
                        filters.doctor_id === null
                            ? ALL
                            : String(filters.doctor_id)
                    }
                    onValueChange={(value) => {
                        const doctorId = value === ALL ? null : Number(value);
                        const keepsBranch = branchOptions(
                            doctors,
                            doctorId,
                        ).some((branch) => branch.id === filters.branch_id);

                        apply({
                            doctor_id: doctorId,
                            branch_id: keepsBranch ? filters.branch_id : null,
                        });
                    }}
                >
                    <SelectTrigger
                        id="filter-doctor"
                        className={SELECT_TRIGGER}
                        {...errorProps(
                            { 'filter-doctor': errors.doctor_id },
                            'filter-doctor',
                        )}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL} className={SELECT_ITEM}>
                            Semua dokter
                        </SelectItem>
                        {doctors.map((doctor) => (
                            <SelectItem
                                key={doctor.id}
                                value={String(doctor.id)}
                                className={SELECT_ITEM}
                            >
                                {doctor.display_name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError
                    id="filter-doctor-error"
                    message={errors.doctor_id}
                />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="filter-branch">Cabang</Label>
                <Select
                    value={
                        filters.branch_id === null
                            ? ALL
                            : String(filters.branch_id)
                    }
                    onValueChange={(value) =>
                        apply({
                            branch_id: value === ALL ? null : Number(value),
                        })
                    }
                >
                    <SelectTrigger
                        id="filter-branch"
                        className={SELECT_TRIGGER}
                        {...errorProps(
                            { 'filter-branch': errors.branch_id },
                            'filter-branch',
                        )}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL} className={SELECT_ITEM}>
                            Semua cabang
                        </SelectItem>
                        {branches.map((branch) => (
                            <SelectItem
                                key={branch.id}
                                value={String(branch.id)}
                                className={SELECT_ITEM}
                            >
                                {branch.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError
                    id="filter-branch-error"
                    message={errors.branch_id}
                />
            </div>
        </div>
    );
}
