import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';

/** Bentuk `Resource::collection($paginator)` Laravel (D-255): `data` satu halaman + `meta` + `links` untuk `Pagination`. */
export type Paginated<T> = {
    data: T[];
    meta: PaginationMeta;
    links: PaginationLinks;
};

/** Halaman satu baris/kosong untuk test dan state awal: `last_page` 1 sehingga `Pagination` tidak tampil. */
export function singlePage<T>(data: T[]): Paginated<T> {
    return {
        data,
        meta: {
            total: data.length,
            last_page: 1,
            from: data.length === 0 ? null : 1,
            to: data.length === 0 ? null : data.length,
        },
        links: { prev: null, next: null },
    };
}
