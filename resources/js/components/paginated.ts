import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';

/** Sama dengan `ListPagination::PER_PAGE` dan `pageSize` bawaan TanStack Table. */
export const DEFAULT_PAGE_SIZE = 10;

/** Bentuk `Resource::collection($paginator)` Laravel (D-255): `data` satu halaman + `meta` + `links` untuk `Pagination`. */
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
