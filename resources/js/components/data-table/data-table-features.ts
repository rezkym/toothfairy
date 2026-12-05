import {
    createColumnHelper,
    metaHelper,
    rowPaginationFeature,
    rowSelectionFeature,
    rowSortingFeature,
    tableFeatures,
} from '@tanstack/react-table';
import type { RowData } from '@tanstack/react-table';

/**
 * Pengaturan tampilan per kolom (D-265): penempatan sel di grid ponsel ditulis di sini, bukan per sel di halaman.
 * Kelas Tailwind harus string utuh (Tailwind memindai teks).
 */
export type DataTableColumnMeta = {
    /** Kelas `<td>`, termasuk penempatan grid ponsel (`col-start-*`, `row-start-*`, `col-span-*`). */
    cell?: string;
    /** Kelas `<th>`. */
    head?: string;
    /** Sufiks `data-test` sel: `{data-test baris}-{testId}`. */
    testId?: string;
    /** Judul kolom hanya untuk pembaca layar (kolom Aksi). */
    hideHeader?: boolean;
};

// Urut, cari, dan paginasi dikerjakan server: `manualSorting` dan `manualPagination` (halaman dan jumlah baris dari
// `meta` paginator Laravel). Cari tidak memakai filter TanStack: kata cari dikirim ke server (`q`).
export const dataTableFeatures = tableFeatures({
    rowSortingFeature,
    rowPaginationFeature,
    rowSelectionFeature,
    columnMeta: metaHelper<DataTableColumnMeta>(),
});

export type DataTableFeatures = typeof dataTableFeatures;

/** Pembuat kolom: `id` kolom yang dapat diurutkan = kunci whitelist `ListSort` di server; `header` wajib string. */
export function createDataTableColumnHelper<Row extends RowData>() {
    return createColumnHelper<DataTableFeatures, Row>();
}
