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
