import { router, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    resetQuery,
    SEARCH_KEY,
    searchQuery,
} from '@/components/data-table/data-table-query';
import { RESET_FILTERS_LABEL } from '@/components/data-table/data-table-text';
import { SearchField } from '@/components/search-field';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type DataTableToolbarProps = {
    /** Alamat halaman daftar tujuan pencarian dan Reset. */
    url: string;
    /** Kolom cari (tanpa ini toolbar hanya memuat filter); `search.name` = kunci query bila bukan `q`. */
    search?: Omit<
        ComponentProps<typeof SearchField>,
        'url' | 'value' | 'params'
    >;
    /** Kunci halaman semua daftar di halaman ini; semuanya kembali ke halaman 1 saat mencari atau Reset. */
    pageKeys?: string[];
    /** Filter halaman (mis. `DataTableFilterSelect`, `DateRangeFilter`), tampil sebaris setelah kolom cari. */
    filters?: ReactNode;
    /** Kunci query filter halaman yang dikosongkan "Reset" (kunci cari selalu ikut), mis. `['log_name', 'date_from', 'date_to']`. */
    filterKeys?: string[];
    /** Awalan `data-test`; tombol Reset = `{data-test}-reset`. */
    'data-test'?: string;
};

/**
 * Bar atas Data Table (keputusan user 25 Nov 2026, tata letak "satu bar atas"): kolom cari berikon, filter halaman, dan
 * "Reset" (hanya bila cari atau filter aktif) dalam satu baris yang turun baris di layar sempit (tidak ada kontrol yang
 * disembunyikan). Kata cari dan filter dibaca dari URL yang berlaku; mencari membuang kunci halaman semua daftar
 * (`pageKeys`). "Reset" membuang kata cari, `filterKeys`, dan kunci halaman, mempertahankan urut dan jumlah baris, memuat
 * ulang keadaan halaman (isian lokal ikut kosong), lalu memindah fokus ke kolom cari. Urutan DOM = urutan tampilan.
 */
export function DataTableToolbar({
    url,
    search,
    pageKeys = [DEFAULT_QUERY_KEYS.page],
    filters,
    filterKeys = [],
    'data-test': testId = 'data-table-toolbar',
}: DataTableToolbarProps) {
    const query = parseQuery(usePage().url);
    const searchKey = search?.name ?? SEARCH_KEY;
    const resetKeys = search ? [searchKey, ...filterKeys] : filterKeys;
    const isFiltered = resetKeys.some(
        (key) => query[key] !== undefined && query[key] !== '',
    );

    function reset(): void {
        router.get(url, resetQuery(query, [...resetKeys, ...pageKeys]), {
            preserveScroll: true,
            replace: true,
            onSuccess: () => {
                if (search) {
                    document.getElementById(search.id)?.focus();
                }
            },
        });
    }

    return (
        <div data-test={testId} className="flex flex-wrap items-start gap-3">
            {search && (
                <div className="w-full md:w-72 lg:w-80">
                    <SearchField
                        {...search}
                        url={url}
                        value={query[searchKey] ?? null}
                        params={searchQuery(query, [searchKey, ...pageKeys])}
                    />
                </div>
            )}
            {filters}
            {isFiltered && (
                <Button
                    type="button"
                    variant="ghost"
                    data-test={`${testId}-reset`}
                    className="text-base md:text-sm"
                    onClick={reset}
                >
                    <X aria-hidden />
                    {RESET_FILTERS_LABEL}
                </Button>
            )}
        </div>
    );
}

/**
 * Pembungkus satu kontrol di slot `filters`: ponsel tumbuh mengisi baris (dua kolom bila muat), mulai 768px selebar isinya.
 * `wide` untuk kontrol berteks panjang (rentang tanggal) agar di ponsel memakai satu baris sendiri.
 */
export function DataTableFilterItem({
    wide = false,
    children,
}: {
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid min-w-0 grow gap-1 md:grow-0 md:basis-auto',
                wide ? 'basis-full sm:basis-64' : 'basis-40',
            )}
        >
            {children}
        </div>
    );
}
