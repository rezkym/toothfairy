import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';

/** Paginator Resource Laravel `{data, links, meta}` yang dikirim server untuk daftar berpaginasi (D-255). */
export type Paginated<T> = {
    data: T[];
    links: PaginationLinks;
    meta: PaginationMeta;
};

/** Panjang maksimum kolom cari daftar petugas; sama dengan `App\Support\ListSearch::MAX_LENGTH`. */
export const LIST_SEARCH_MAX_LENGTH = 100;
