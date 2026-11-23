import { router, usePage } from '@inertiajs/react';
import { functionalUpdate, useTable } from '@tanstack/react-table';
import type {
    ColumnDef,
    ReactTable,
    RowData,
    RowSelectionState,
} from '@tanstack/react-table';
import { useState } from 'react';
import {
    DEFAULT_QUERY_KEYS,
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
import type { Paginated } from '@/components/paginated';

const NO_SELECTION: RowSelectionState = {};

type SelectionOptions<Row extends RowData> =
    | { selectable?: true; getRowLabel: (row: Row) => string }
    | { selectable: false; getRowLabel?: never };

export type DataTableOptions<Row extends RowData> = {
    /** Dibuat dengan `createDataTableColumnHelper`; taruh di module scope (TanStack butuh referensi stabil). */
    columns: ColumnDef<DataTableFeatures, Row>[];
    rows: Row[];
    /** `meta` dan `links` paginator Laravel; tanpa ini tidak ada paginasi (antrean). */
    paginator?: Pick<Paginated<Row>, 'meta' | 'links'>;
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
    paginator?: Pick<Paginated<Row>, 'meta' | 'links'>;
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
 * keadaan urut dibaca dari URL yang sedang berlaku. Pilihan baris hanya keadaan tampilan dan di-reset saat URL berubah.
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

    const instance = useTable({
        features: dataTableFeatures,
        columns,
        data: rows,
        getRowId,
        manualSorting: true,
        defaultColumn: { enableSorting: false },
        state: {
            rowSelection,
            sorting: sort
                ? [{ id: sort.column, desc: sort.direction === 'desc' }]
                : [],
        },
        onRowSelectionChange: (updater) =>
            setSelection({
                url: currentUrl,
                value: functionalUpdate(updater, rowSelection),
            }),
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
