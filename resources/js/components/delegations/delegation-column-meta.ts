import type { DataTableColumnMeta } from '@/components/data-table/data-table-features';

/**
 * Penempatan sel grid ponsel yang sama di keempat tabel delegasi (design/03 §6, D-171): baris 1 nama + status, baris 2 cabang
 * + aksi, baris 3 chip field, baris 4 berlaku sampai, baris 5 alasan. Kelas Tailwind harus string utuh.
 */
/** Tombol urut judul kolom boleh membungkus ("Berlaku sampai") agar tabel tujuh kolom muat di 768px (design/03 §6, K1). */
const SORT_HEAD =
    '[&_button]:h-auto [&_button]:py-1 [&_button]:text-left [&_button]:whitespace-normal';

/** D-332: di bentuk tabel (kolom ≥ 35rem) kolom ini disembunyikan dan isinya pindah ke dialog/sheet "Detail". */
const HIDDEN_IN_TABLE = '@table:hidden';

export const NAME_META: DataTableColumnMeta = {
    head: SORT_HEAD,
    cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold break-words @table:text-sm @table:font-medium',
};
export const OPEN_NAME_META: DataTableColumnMeta = {
    head: SORT_HEAD,
    cell: 'col-start-1 row-start-1 min-w-0',
};
export const FIELDS_META: DataTableColumnMeta = {
    head: HIDDEN_IN_TABLE,
    testId: 'fields',
    cell: '@table:hidden col-span-2 col-start-1 row-start-3 min-w-0',
};
export const BRANCH_META: DataTableColumnMeta = {
    head: `${SORT_HEAD} ${HIDDEN_IN_TABLE}`,
    testId: 'branch',
    cell: '@table:hidden col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground @table:text-foreground',
};
export const VALID_UNTIL_META: DataTableColumnMeta = {
    head: SORT_HEAD,
    testId: 'valid-until',
    cell: 'col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums',
};
export const REASON_META: DataTableColumnMeta = {
    head: HIDDEN_IN_TABLE,
    testId: 'reason',
    cell: '@table:hidden col-span-2 col-start-1 row-start-5 min-w-0 text-sm text-muted-foreground @table:[&_button]:h-auto @table:[&_button]:py-2 @table:[&_button]:whitespace-normal',
};
export const STATUS_META: DataTableColumnMeta = {
    testId: 'status',
    cell: 'col-start-2 row-start-1 text-right @table:text-left',
};
export const ACTIONS_META: DataTableColumnMeta = {
    hideHeader: true,
    cell: 'col-start-2 row-start-2 self-center text-right',
};
/** Kolom "Aksi" yang hanya berisi tombol "Detail" (bentuk tabel): sel kosong di bentuk ringkas, jadi disembunyikan (D-332, A2). */
export const DETAIL_ONLY_META: DataTableColumnMeta = {
    hideHeader: true,
    head: 'hidden @table:table-cell',
    cell: 'hidden text-right @table:table-cell',
};
