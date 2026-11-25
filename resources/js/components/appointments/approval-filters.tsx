import { router, usePage } from '@inertiajs/react';
import { approvalsUrl } from '@/components/appointments/approval-options';
import type { ApprovalFilters as Filters } from '@/components/appointments/approval-options';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    readSort,
} from '@/components/data-table/data-table-query';
import type { ActiveSort } from '@/components/data-table/data-table-query';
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
import type { SessionDoctor } from '@/components/sessions/session-options';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const ALL = 'all';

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
 * Filter "Dokter", "Cabang", "Tanggal" halaman persetujuan (design/06 §4, D-122 butir 3): langsung diterapkan,
 * memakai ulang helper sesi (`branchOptions`, `isCompleteDate`). Tanggal kosong = semua tanggal (D-121).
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
    const branches = branchOptions(doctors, filters.doctor_id);
    // Urutan pilihan pengguna dibaca dari URL dan ikut terbawa (D-265), seperti `q`.
    const query = parseQuery(usePage().url);
    const sort = readSort(query, DEFAULT_QUERY_KEYS);
    const perPage = query[DEFAULT_QUERY_KEYS.perPage];
    const apply = (changes: Partial<Filters>) =>
        // URL baru tanpa `page`: ganti filter kembali ke halaman pertama.
        visitFilters({ ...filters, ...changes }, sort, perPage);

    return (
        <div data-test="approval-filters" className="grid gap-4 md:grid-cols-3">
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

            <div className="grid gap-2">
                <Label htmlFor="filter-date">Tanggal</Label>
                <Input
                    id="filter-date"
                    type="date"
                    defaultValue={filters.date ?? ''}
                    key={filters.date ?? ''}
                    className="bg-card tabular-nums"
                    onChange={(event) => {
                        const value = event.target.value;

                        if (value === '' && filters.date !== null) {
                            apply({ date: null });
                        } else if (
                            isCompleteDate(value) &&
                            value !== filters.date
                        ) {
                            apply({ date: value });
                        }
                    }}
                    {...errorProps(
                        { 'filter-date': errors.date },
                        'filter-date',
                    )}
                />
                <InputError id="filter-date-error" message={errors.date} />
            </div>
        </div>
    );
}
