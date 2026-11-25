import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { auditLogUrl } from '@/components/admin/audit-log-options';
import type {
    AuditLogFilterValues,
    AuditLogOption,
} from '@/components/admin/audit-log-options';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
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
import { Spinner } from '@/components/ui/spinner';
import { useDebouncedSearch } from '@/hooks/use-debounced-search';

/** Radix Select tidak menerima nilai kosong: "Semua jenis log" memakai sentinel yang dibuang dari query. */
const ALL = 'all';

/** Tanggal `type=date` lengkap (`Y-m-d`) sebelum dikirim. */
const COMPLETE_DATE = /^\d{4}-\d{2}-\d{2}$/;

/** `aria-describedby` gabungan galat dan bantuan (design/04 §2.1); undefined bila keduanya tidak ada. */
function describedBy(id: string, hasError: boolean, hasHelp: boolean) {
    const ids = [
        hasError ? `${id}-error` : null,
        hasHelp ? `${id}-help` : null,
    ].filter((value) => value !== null);

    return ids.length > 0 ? ids.join(' ') : undefined;
}

function DateField({
    id,
    label,
    value,
    error,
    showHelp,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    error?: string;
    showHelp: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid min-w-0 gap-2 xl:w-40 xl:flex-none">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                type="date"
                value={value}
                className="bg-card tabular-nums"
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy(id, Boolean(error), showHelp)}
                onChange={(event) => onChange(event.target.value)}
            />
            <InputError id={`${id}-error`} message={error} />
            {showHelp && (
                <p id={`${id}-help`} className="text-sm text-muted-foreground">
                    Isi kedua tanggal untuk memakai rentang.
                </p>
            )}
        </div>
    );
}

/**
 * Bar filter `admin/audit-log` (design/06 §5, D-219 a), tanpa tombol "Cari"/"Terapkan": Select "Jenis log" langsung berlaku saat
 * berubah; kolom "Pengguna" (nama saja) cari otomatis setelah jeda atau Enter lewat `useDebouncedSearch`, hook yang sama dengan
 * `SearchField`; "Tanggal mulai"/"Tanggal akhir" dikirim saat berubah, hanya bila KEDUANYA terisi lengkap (server mewajibkan
 * pasangan, D-218), dan mengosongkan keduanya menghapus rentang. Baru satu tanggal terisi = bantuan di bawah field yang kosong.
 * Semua perubahan kembali ke halaman 1; filter lain, kata kunci di kolom, urutan kolom, dan jumlah baris ikut terbawa. Galat
 * validasi GET dari server (mis. tanggal akhir sebelum tanggal mulai) tampil di bawah field terkait. Tanpa tombol "Hapus filter"
 * (keputusan orchestrator D-219).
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
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const {
        query: causer,
        processing,
        change: changeCauser,
        submit,
        cancel,
    } = useDebouncedSearch({
        value: filters.causer,
        visit: (keyword, options) =>
            router.get(
                auditLogUrl({ ...filters, causer: keyword }, sort, perPage),
                {},
                options,
            ),
    });

    /** Select dan tanggal: kata di kolom Pengguna ikut terkirim, jadi jeda yang masih berjalan dibatalkan. */
    function apply(next: AuditLogFilterValues): void {
        cancel();
        router.get(
            auditLogUrl({ ...next, causer }, sort, perPage),
            {},
            { preserveScroll: true, preserveState: true },
        );
    }

    function search(event: FormEvent): void {
        event.preventDefault();
        submit();
    }

    function changeDate(key: 'date_from' | 'date_to', value: string): void {
        const from = key === 'date_from' ? value : dateFrom;
        const to = key === 'date_to' ? value : dateTo;

        setDateFrom(from);
        setDateTo(to);

        if (COMPLETE_DATE.test(from) && COMPLETE_DATE.test(to)) {
            if (from !== filters.date_from || to !== filters.date_to) {
                apply({ ...filters, date_from: from, date_to: to });
            }
        } else if (
            from === '' &&
            to === '' &&
            (filters.date_from !== null || filters.date_to !== null)
        ) {
            apply({ ...filters, date_from: null, date_to: null });
        }
    }

    const onlyOneDate = (dateFrom === '') !== (dateTo === '');

    return (
        <div
            data-test="audit-log-filters"
            className="grid gap-4 xl:flex xl:items-start"
        >
            <div className="grid min-w-0 gap-2 xl:w-56 xl:flex-none">
                <Label htmlFor="audit-log-name">Jenis log</Label>
                <Select
                    value={filters.log_name ?? ALL}
                    onValueChange={(next) =>
                        apply({
                            ...filters,
                            log_name: next === ALL ? null : next,
                        })
                    }
                >
                    <SelectTrigger
                        id="audit-log-name"
                        className={SELECT_TRIGGER}
                        aria-invalid={errors.log_name ? true : undefined}
                        aria-describedby={
                            errors.log_name ? 'audit-log-name-error' : undefined
                        }
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL} className={SELECT_ITEM}>
                            Semua jenis log
                        </SelectItem>
                        {logNames.map((option) => (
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
                <InputError
                    id="audit-log-name-error"
                    message={errors.log_name}
                />
            </div>

            <form
                role="search"
                className="grid min-w-0 gap-2 xl:max-w-100 xl:flex-1"
                onSubmit={search}
            >
                <div className="flex items-center gap-2">
                    <Label htmlFor="audit-log-causer">Pengguna</Label>
                    {/* Ruang tetap untuk indikator memuat agar tata letak tidak bergeser. */}
                    <span className="flex size-4 items-center">
                        {processing && <Spinner aria-label="Memuat hasil" />}
                    </span>
                </div>
                <Input
                    id="audit-log-causer"
                    type="search"
                    autoComplete="off"
                    placeholder="Nama pengguna"
                    maxLength={LIST_SEARCH_MAX_LENGTH}
                    value={causer}
                    aria-invalid={errors.causer ? true : undefined}
                    aria-describedby={
                        errors.causer ? 'audit-log-causer-error' : undefined
                    }
                    onChange={(event) => changeCauser(event.target.value)}
                    className="min-w-0 bg-card"
                />
                <InputError
                    id="audit-log-causer-error"
                    message={errors.causer}
                />
            </form>

            <div className="grid grid-cols-2 gap-3 xl:flex xl:gap-2">
                <DateField
                    id="audit-log-date-from"
                    label="Tanggal mulai"
                    value={dateFrom}
                    error={errors.date_from}
                    showHelp={onlyOneDate && dateFrom === ''}
                    onChange={(value) => changeDate('date_from', value)}
                />
                <DateField
                    id="audit-log-date-to"
                    label="Tanggal akhir"
                    value={dateTo}
                    error={errors.date_to}
                    showHelp={onlyOneDate && dateTo === ''}
                    onChange={(value) => changeDate('date_to', value)}
                />
            </div>
        </div>
    );
}
