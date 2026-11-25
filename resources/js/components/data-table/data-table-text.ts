import type { SortDirection } from '@/components/data-table/data-table-query';

export const SORT_BY_LABEL = 'Urutkan menurut';

export const DEFAULT_ORDER_LABEL = 'Urutan bawaan';

export const SELECT_ALL_LABEL = 'Pilih semua baris di halaman ini';

const DIRECTION_LABEL: Record<SortDirection, string> = {
    asc: 'menaik',
    desc: 'menurun',
};

export const sortButtonLabel = (title: string): string => `Urutkan ${title}`;

export const sortOptionLabel = (
    title: string,
    direction: SortDirection,
): string => `${title}, ${DIRECTION_LABEL[direction]}`;

export const selectRowLabel = (name: string): string => `Pilih ${name}`;

export const selectionSummary = (selected: number, total: number): string =>
    `${selected} dari ${total} baris dipilih`;

export const PAGE_SIZE_LABEL = 'Baris per halaman';

export const FIRST_PAGE_LABEL = 'Ke halaman pertama';

export const PREVIOUS_PAGE_LABEL = 'Ke halaman sebelumnya';

export const NEXT_PAGE_LABEL = 'Ke halaman berikutnya';

export const LAST_PAGE_LABEL = 'Ke halaman terakhir';

export const pageOfLabel = (page: number, pageCount: number): string =>
    `Halaman ${page} dari ${pageCount}`;

/** Rentang tanpa kata benda "1–10 dari 32" (pola `ui/pagination`); halaman kosong atau di luar batas = "0 dari {total}". */
export const rangeLabel = (
    from: number | null,
    to: number | null,
    total: number,
): string =>
    from === null || to === null
        ? `0 dari ${total}`
        : `${from}–${to} dari ${total}`;
