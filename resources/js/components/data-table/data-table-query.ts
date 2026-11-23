/** Kunci query satu daftar; halaman dengan beberapa daftar memberi kunci berbeda per daftar (D-265). */
export type DataTableKeys = { page: string; sort: string; direction: string };

/** Sama dengan `ListSort::DEFAULT_SORT_KEY` dan `DEFAULT_DIRECTION_KEY`, dan `page` paginator Laravel. */
export const DEFAULT_QUERY_KEYS: DataTableKeys = {
    page: 'page',
    sort: 'sort',
    direction: 'direction',
};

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

/** Query yang dibawa kotak cari: tanpa `q` lama dan tanpa kunci halaman semua daftar (kembali ke halaman 1). */
export function searchQuery(query: Query, pageKeys: string[]): Query {
    return omit(query, [SEARCH_KEY, ...pageKeys]);
}
