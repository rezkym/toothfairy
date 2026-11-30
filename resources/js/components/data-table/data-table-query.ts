/**
 * Kunci query satu daftar; halaman dengan beberapa daftar memberi kunci berbeda per daftar (D-265), mis.
 * `schedules_page`, `schedules_per_page`. `perPage` kosong = `per_page`.
 */
export type DataTableKeys = {
    page: string;
    sort: string;
    direction: string;
    perPage?: string;
};

/**
 * Sama dengan `ListSort::DEFAULT_SORT_KEY` dan `DEFAULT_DIRECTION_KEY`, `page` paginator Laravel, dan
 * `ListPagination::DEFAULT_KEY`.
 */
export const DEFAULT_QUERY_KEYS = {
    page: 'page',
    sort: 'sort',
    direction: 'direction',
    perPage: 'per_page',
} satisfies Required<DataTableKeys>;

/** Kunci jumlah baris per halaman satu daftar. */
export function perPageKey(keys: DataTableKeys): string {
    return keys.perPage ?? DEFAULT_QUERY_KEYS.perPage;
}

/** Kata cari bersama semua daftar satu halaman (`SearchListRequest`). */
export const SEARCH_KEY = 'q';

export type SortDirection = 'asc' | 'desc';

export type ActiveSort = { column: string; direction: SortDirection };

export type Query = Record<string, string>;

function omit(query: Query, names: string[]): Query {
    return Object.fromEntries(
        Object.entries(query).filter(([name]) => !names.includes(name)),
    );
}

/** Query string dari `usePage().url` (path + query). */
export function parseQuery(url: string): Query {
    return Object.fromEntries(new URLSearchParams(url.split('?')[1] ?? ''));
}

/** Urutan yang sedang berlaku untuk satu daftar; `null` = urutan bawaan halaman. */
export function readSort(query: Query, keys: DataTableKeys): ActiveSort | null {
    const column = query[keys.sort];

    if (column === undefined) {
        return null;
    }

    return {
        column,
        direction: query[keys.direction] === 'desc' ? 'desc' : 'asc',
    };
}

/** Siklus judul kolom: asc → desc → kembali ke urutan bawaan; kolom lain mulai dari asc. */
export function nextSort(
    current: ActiveSort | null,
    column: string,
): ActiveSort | null {
    if (current?.column !== column) {
        return { column, direction: 'asc' };
    }

    return current.direction === 'asc' ? { column, direction: 'desc' } : null;
}

/** Query setelah urut berubah: kunci daftar ini diganti, halaman daftar ini kembali ke 1, sisanya terbawa. */
export function sortQuery(
    query: Query,
    keys: DataTableKeys,
    sort: ActiveSort | null,
): Query {
    const rest = omit(query, [keys.page, keys.sort, keys.direction]);

    return sort === null
        ? rest
        : {
              ...rest,
              [keys.sort]: sort.column,
              [keys.direction]: sort.direction,
          };
}

/**
 * Query setelah halaman atau jumlah baris berubah (`pageIndex` mulai 0). Jumlah baris berubah → halaman kembali ke 1;
 * halaman 1 dan jumlah baris bawaan tidak ditulis ke URL. Kunci lain (urut, cari, filter, daftar lain) terbawa.
 */
export function paginationQuery(
    query: Query,
    keys: DataTableKeys,
    next: { pageIndex: number; pageSize: number },
    current: { pageSize: number },
    defaultPageSize: number,
): Query {
    const perPage = perPageKey(keys);
    const rest = omit(query, [keys.page, perPage]);
    const pageIndex = next.pageSize === current.pageSize ? next.pageIndex : 0;

    return {
        ...rest,
        ...(next.pageSize !== defaultPageSize && {
            [perPage]: String(next.pageSize),
        }),
        ...(pageIndex > 0 && { [keys.page]: String(pageIndex + 1) }),
    };
}

/** Query yang dibawa kotak cari: tanpa `q` lama dan tanpa kunci halaman semua daftar (kembali ke halaman 1). */
export function searchQuery(query: Query, pageKeys: string[]): Query {
    return omit(query, [SEARCH_KEY, ...pageKeys]);
}

/**
 * Query setelah satu filter daftar (mis. `role`) berubah: kunci halaman semua daftar dibuang (kembali ke halaman 1), filter
 * diganti (`null` = dibuang), dan sisanya (`q`, urut, jumlah baris, filter lain) terbawa.
 */
export function filterQuery(
    query: Query,
    pageKeys: string[],
    name: string,
    value: string | null,
): Query {
    const rest = omit(query, [...pageKeys, name]);

    return value === null ? rest : { ...rest, [name]: value };
}

/**
 * Query setelah tombol "Reset" bar atas: kata cari, filter halaman, dan kunci halaman semua daftar dibuang (`names`);
 * urut dan jumlah baris per halaman terbawa.
 */
export function resetQuery(query: Query, names: string[]): Query {
    return omit(query, names);
}
