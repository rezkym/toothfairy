/** Sama dengan `ListPagination::PER_PAGE` dan `pageSize` bawaan TanStack Table. */
export const DEFAULT_PAGE_SIZE = 10;

/** `meta` paginator Laravel (`Resource::collection($paginator)`); `current_page` dan `per_page` = `pageIndex` + 1 dan `pageSize` TanStack. */
export type PaginationMeta = {
    /**
     * Halaman yang tampil (mulai 1). Selalu dikirim Laravel; opsional hanya agar objek `meta` lama (tanpa kolom ini) tetap
     * sah, dengan cadangan halaman 1.
     */
    current_page?: number;
    last_page: number;
    /** Baris per halaman yang dipakai server (`ListPagination`). Cadangan: `DEFAULT_PAGE_SIZE`. */
    per_page?: number;
    from: number | null;
    to: number | null;
    total: number;
};

/** `links` paginator Laravel (`withQueryString`). */
export type PaginationLinks = {
    prev: string | null;
    next: string | null;
};

/** Bentuk `Resource::collection($paginator)` Laravel (D-255): `data` satu halaman + `meta` + `links`. */
export type Paginated<T> = {
    data: T[];
    meta: PaginationMeta;
    links: PaginationLinks;
};

/** Satu-satunya halaman (berisi `data` atau kosong) untuk test dan state awal: `last_page` 1. */
export function singlePage<T>(data: T[]): Paginated<T> {
    return {
        data,
        meta: {
            total: data.length,
            current_page: 1,
            last_page: 1,
            per_page: Math.max(data.length, DEFAULT_PAGE_SIZE),
            from: data.length === 0 ? null : 1,
            to: data.length === 0 ? null : data.length,
        },
        links: { prev: null, next: null },
    };
}
