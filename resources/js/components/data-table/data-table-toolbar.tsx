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
import { SearchSlotProvider } from '@/components/data-table/data-table-search-slot';
import { RESET_FILTERS_LABEL } from '@/components/data-table/data-table-text';
import { SearchField } from '@/components/search-field';
import { Button } from '@/components/ui/button';
import { useIsPhone } from '@/hooks/use-is-phone';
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
    /** Filter halaman (mis. `DataTableFilterSelect`, `DateRangeFilter`), baris 1 bersama "Reset"; tanpa filter baris 1 tidak ada. */
    filters?: ReactNode;
    /** Kunci query filter halaman yang dikosongkan "Reset" (kunci cari selalu ikut), mis. `['log_name', 'date_from', 'date_to']`. */
    filterKeys?: string[];
    /** Awalan `data-test`; tombol Reset = `{data-test}-reset`. Melekat pada baris filter, atau pada kelompok cari bila tanpa filter. */
    'data-test'?: string;
    /**
     * Tabel berpaginasi milik halaman ini (satu `DataTable` dengan prop `pagination`, atau `DataTableTopRow` milik halaman).
     * Dengan children, kolom cari dirender di baris atas tabel sejajar "Baris per halaman" (≥768px) atau di baris sendiri
     * sebelum baris atas tabel (ponsel). Tanpa children (halaman multi-tabel, Laporan) toolbar merender kolom cari sendiri,
     * rata kanan.
     */
    children?: ReactNode;
};

/** Bagian bar atas yang dirakit sekali lalu ditempatkan menurut mode (dengan atau tanpa tabel di dalamnya). */
type ToolbarParts = {
    /** Baris 1: filter halaman + "Reset"; `null` bila halaman tanpa filter. */
    filterRow: ReactNode;
    /** Kelompok cari: [Reset (hanya bila tanpa filter)] + kolom cari; `null` bila tanpa `search`. */
    searchGroup: ReactNode;
};

function useToolbarParts({
    url,
    search,
    pageKeys = [DEFAULT_QUERY_KEYS.page],
    filters,
    filterKeys = [],
    'data-test': testId = 'data-table-toolbar',
}: DataTableToolbarProps): ToolbarParts {
    const query = parseQuery(usePage().url);
    const searchKey = search?.name ?? SEARCH_KEY;
    const resetKeys = search ? [searchKey, ...filterKeys] : filterKeys;
    const isFiltered = resetKeys.some(
        (key) => query[key] !== undefined && query[key] !== '',
    );
    const hasFilters = filters !== undefined;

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

    const resetButton = isFiltered && (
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
    );

    return {
        filterRow: hasFilters && (
            <div
                data-test={testId}
                data-slot="data-table-filters"
                className="flex flex-wrap items-start gap-3"
            >
                {filters}
                {resetButton}
            </div>
        ),
        searchGroup: search && (
            <div
                data-test={hasFilters ? undefined : testId}
                data-slot="data-table-search"
                className="flex w-full items-start gap-2 md:ml-auto md:w-auto"
            >
                {!hasFilters && resetButton}
                <div className="min-w-0 grow md:w-96 md:grow-0">
                    <SearchField
                        {...search}
                        url={url}
                        value={query[searchKey] ?? null}
                        params={searchQuery(query, [searchKey, ...pageKeys])}
                    />
                </div>
            </div>
        ),
    };
}

/** Tanpa tabel di dalamnya: baris 1 filter, baris 2 kolom cari rata kanan (selebar layar di ponsel). */
function StandaloneToolbar(props: DataTableToolbarProps) {
    const { filterRow, searchGroup } = useToolbarParts(props);

    return (
        <div className="space-y-3">
            {filterRow}
            {searchGroup && (
                <div className="flex md:justify-end">{searchGroup}</div>
            )}
        </div>
    );
}

/**
 * Dengan tabel di dalamnya: kolom cari dirender di SATU tempat menurut lebar layar (urutan DOM = urutan tampilan di kedua
 * lebar, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal): ≥768px di baris atas tabel lewat context (sejajar "Baris per halaman"); <768px di baris sendiri
 * sesudah baris filter dan sebelum "Urutkan menurut | Baris". Melewati 768px di tengah mengetik memasang ulang kolom cari
 * (isian yang belum terkirim hilang; diterima, D-331).
 */
function ToolbarWithTable({ children, ...props }: DataTableToolbarProps) {
    const { filterRow, searchGroup } = useToolbarParts(props);
    const isPhone = useIsPhone();

    return (
        <div className="space-y-3">
            {filterRow}
            {isPhone && searchGroup}
            <SearchSlotProvider value={isPhone ? null : searchGroup}>
                {children}
            </SearchSlotProvider>
        </div>
    );
}

/**
 * Bar atas Data Table (keputusan user 25 Nov 2026 "satu bar atas", disusun ulang menjadi dua baris oleh keputusan user
 * 2 Des 2026, D-331). Baris 1: filter halaman + "Reset" (hanya bila halaman punya filter). Baris 2 (baris atas tabel):
 * "Baris per halaman" di kiri, kolom cari di kanan; tanpa filter, "Reset" (hanya bila cari aktif) di kiri kolom cari. Kata cari
 * dan filter dibaca dari URL yang berlaku; mencari membuang kunci halaman semua daftar (`pageKeys`). "Reset" membuang kata
 * cari, `filterKeys`, dan kunci halaman, mempertahankan urut dan jumlah baris, memuat ulang keadaan halaman (isian lokal ikut
 * kosong), lalu memindah fokus ke kolom cari. Urutan DOM = urutan tampilan (urutan Tab: filter → Reset → Baris per halaman →
 * Cari → tabel).
 */
export function DataTableToolbar(props: DataTableToolbarProps) {
    return props.children === undefined ? (
        <StandaloneToolbar {...props} />
    ) : (
        <ToolbarWithTable {...props} />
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
