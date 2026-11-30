import { router, usePage } from '@inertiajs/react';
import { functionalUpdate, useTable } from '@tanstack/react-table';
import type {
    ColumnDef,
    PaginationState,
    ReactTable,
    RowData,
    RowSelectionState,
} from '@tanstack/react-table';
import { useState } from 'react';
import {
    DEFAULT_QUERY_KEYS,
    paginationQuery,
    parseQuery,
    readSort,
    sortQuery,
} from '@/components/data-table/data-table-query';
import type {
    ActiveSort,
    DataTableKeys,
} from '@/components/data-table/data-table-query';
import {
    dataTableFeatures,
    type DataTableFeatures,
} from '@/components/data-table/data-table-features';
import { DEFAULT_PAGE_SIZE } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';

const NO_SELECTION: RowSelectionState = {};

type Paginator<Row> = Pick<Paginated<Row>, 'meta' | 'links'>;

/** Halaman tanpa paginator (antrean): satu halaman berisi semua baris. */
function paginationState(
    paginator: Paginator<unknown> | undefined,
    rowCount: number,
): PaginationState {
    return paginator
        ? {
              pageIndex: (paginator.meta.current_page ?? 1) - 1,
              pageSize: paginator.meta.per_page ?? DEFAULT_PAGE_SIZE,
          }
        : { pageIndex: 0, pageSize: Math.max(rowCount, DEFAULT_PAGE_SIZE) };
}

type SelectionOptions<Row extends RowData> =
    | { selectable?: true; getRowLabel: (row: Row) => string }
    | { selectable: false; getRowLabel?: never };

export type DataTableOptions<Row extends RowData> = {
    /** Dibuat dengan `createDataTableColumnHelper`; taruh di module scope (TanStack butuh referensi stabil). */
    columns: ColumnDef<DataTableFeatures, Row>[];
    rows: Row[];
    /** `meta` dan `links` paginator Laravel; tanpa ini tidak ada paginasi (antrean). */
    paginator?: Paginator<Row>;
    /** Id baris: pilihan tidak hilang saat data diperbarui (polling). */
    getRowId: (row: Row) => string;
    /** Alamat halaman daftar tujuan `router.get`. */
    url: string;
    keys?: DataTableKeys;
} & SelectionOptions<Row>;

export type DataTableModel<Row extends RowData> = {
    instance: ReactTable<DataTableFeatures, Row>;
    /** Urutan yang berlaku menurut URL; `null` = urutan bawaan halaman. */
    sort: ActiveSort | null;
    sortBy: (next: ActiveSort | null) => void;
    /** Ada bila daftar berpaginasi; `DataTablePagination` memakai `instance` (fitur paginasi TanStack) dan `meta`. */
    paginator?: Paginator<Row>;
    /** `null` bila tidak dapat dipilih (`selectable: false`). */
    select: {
        rowSelection: RowSelectionState;
        getRowLabel: (row: Row) => string;
        /** Id baris terpilih yang masih ada di data, menurut urutan baris (untuk aksi massal, D-271). */
        ids: string[];
        /** Mengosongkan pilihan, mis. setelah aksi massal selesai. */
        clear: () => void;
    } | null;
};

/**
 * Data Table server-driven (D-265): data, urutan, dan paginasi datang dari server lewat query string Inertia;
 * keadaan urut dibaca dari URL yang sedang berlaku, halaman dan jumlah baris dari `meta` paginator
 * (`manualPagination`). Pilihan baris hanya keadaan tampilan dan di-reset saat URL berubah.
 */
export function useDataTable<Row extends RowData>({
    columns,
    rows,
    paginator,
    getRowId,
    url,
    keys = DEFAULT_QUERY_KEYS,
    selectable = true,
    getRowLabel,
}: DataTableOptions<Row>): DataTableModel<Row> {
    const { url: currentUrl } = usePage();
    const query = parseQuery(currentUrl);
    const sort = readSort(query, keys);
    const [selection, setSelection] = useState({
        url: currentUrl,
        value: NO_SELECTION,
    });
    const rowSelection =
        selection.url === currentUrl ? selection.value : NO_SELECTION;
    const pagination = paginationState(paginator, rows.length);

    const instance = useTable({
        features: dataTableFeatures,
        columns,
        data: rows,
        getRowId,
        manualSorting: true,
        manualPagination: true,
        pageCount: paginator?.meta.last_page ?? 1,
        rowCount: paginator?.meta.total ?? rows.length,
        defaultColumn: { enableSorting: false },
        state: {
            rowSelection,
            pagination,
            sorting: sort
                ? [{ id: sort.column, desc: sort.direction === 'desc' }]
                : [],
        },
        onRowSelectionChange: (updater) =>
            setSelection({
                url: currentUrl,
                value: functionalUpdate(updater, rowSelection),
            }),
        onPaginationChange: (updater) =>
            router.get(
                url,
                paginationQuery(
                    query,
                    keys,
                    functionalUpdate(updater, pagination),
                    pagination,
                    DEFAULT_PAGE_SIZE,
                ),
                { preserveState: true, preserveScroll: true },
            ),
    });

    function clearSelection(): void {
        setSelection({ url: currentUrl, value: NO_SELECTION });
    }

    function sortBy(next: ActiveSort | null): void {
        router.get(url, sortQuery(query, keys, next), {
            preserveState: true,
            preserveScroll: true,
        });
    }

    return {
        instance,
        sort,
        sortBy,
        paginator,
        select:
            selectable && getRowLabel
                ? {
                      rowSelection,
                      getRowLabel,
                      ids: instance
                          .getRowModel()
                          .rows.filter((row) => rowSelection[row.id])
                          .map((row) => row.id),
                      clear: clearSelection,
                  }
                : null,
    };
}
