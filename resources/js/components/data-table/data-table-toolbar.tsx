import { usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    SEARCH_KEY,
    searchQuery,
} from '@/components/data-table/data-table-query';
import { SearchField } from '@/components/search-field';

type DataTableToolbarProps = {
    /** Alamat halaman daftar tujuan pencarian. */
    url: string;
    search: Omit<
        ComponentProps<typeof SearchField>,
        'url' | 'value' | 'params'
    >;
    /** Kunci halaman semua daftar di halaman ini; semuanya kembali ke halaman 1 saat mencari. */
    pageKeys?: string[];
};

/**
 * Kotak cari Data Table (D-265): `SearchField` (cari otomatis setelah jeda, Enter langsung) dengan `q` dan filter lain
 * (urut, jumlah baris, tanggal, dokter) dibaca dari URL yang sedang berlaku. Dipasang sekali per halaman; satu kata cari
 * untuk semua daftar halaman itu; kunci halaman semua daftar (`pageKeys`) dibuang. Halaman pasien memberi
 * `search.minLength` (`PATIENT_LIST_SEARCH_MIN_LENGTH`).
 */
export function DataTableToolbar({
    url,
    search,
    pageKeys = [DEFAULT_QUERY_KEYS.page],
}: DataTableToolbarProps) {
    const query = parseQuery(usePage().url);

    return (
        <SearchField
            {...search}
            url={url}
            value={query[SEARCH_KEY] ?? null}
            params={searchQuery(query, pageKeys)}
        />
    );
}
