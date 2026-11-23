import {
    createColumnHelper,
    metaHelper,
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

// Urut dan cari dikerjakan server (manualSorting); paginasi memakai tautan server, bukan fitur paginasi TanStack.
export const dataTableFeatures = tableFeatures({
    rowSortingFeature,
    rowSelectionFeature,
    columnMeta: metaHelper<DataTableColumnMeta>(),
});

export type DataTableFeatures = typeof dataTableFeatures;

/** Pembuat kolom: `id` kolom yang dapat diurutkan = kunci whitelist `ListSort` di server; `header` wajib string. */
export function createDataTableColumnHelper<Row extends RowData>() {
    return createColumnHelper<DataTableFeatures, Row>();
}
