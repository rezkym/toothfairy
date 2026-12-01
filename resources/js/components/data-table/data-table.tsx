import { FlexRender } from '@tanstack/react-table';
import type { Row, RowData } from '@tanstack/react-table';
import type { MouseEvent, ReactNode } from 'react';
import { DataTableHeadCell } from '@/components/data-table/data-table-column-header';
import type { DataTableFeatures } from '@/components/data-table/data-table-features';
import { DataTablePagination } from '@/components/data-table/data-table-pagination';
import { DataTableSortSelect } from '@/components/data-table/data-table-sort-select';
import { selectionSummary } from '@/components/data-table/data-table-text';
import {
    SelectCell,
    SelectHeadCell,
} from '@/components/data-table/select-cells';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    TableLayoutProvider,
    useTableLayout,
} from '@/components/ui/table-layout';
import type { TableLayout } from '@/components/ui/table-layout';
import { cn } from '@/lib/utils';

/** Baris atas menurut patokan lebar (D-330): literal utuh per layout agar Tailwind memindainya. */
const TOP_ROW_CLASS = {
    viewport: 'md:flex-row md:items-center',
    container: '@table:flex-row @table:items-center',
} as const;
const TOP_ROW_NO_SUMMARY_CLASS = {
    viewport: 'md:hidden',
    container: '@table:hidden',
} as const;

/** Baris dengan kolom pilih: satu kolom `auto` tambahan di kanan pada grid ponsel (kolom 1 dan 2 milik halaman tetap). */
const SELECTABLE_ROW_CLASS = 'grid-cols-[minmax(0,1fr)_auto_auto]';

export type DataTableRowProps = {
    'data-test'?: string;
    interactive?: boolean;
    className?: string;
    onClick?: (event: MouseEvent<HTMLTableRowElement>) => void;
};

type DataTableProps<TData extends RowData> = {
    table: DataTableModel<TData>;
    'data-test': string;
    /** Isi satu baris kosong di dalam tabel (judul kolom dan paginasi tetap tampil, D-273) bila tidak ada baris; teksnya milik halaman. */
    emptyState: ReactNode;
    /**
     * Tanpa ini (atau tanpa paginator pada `useDataTable`) tidak ada baris bawah. Dengan ini: `DataTablePagination` di bawah
     * tabel (rentang, "Baris per halaman", "Halaman x dari y", `« ‹ › »`; `data-test` = `testId`, bawaan `{data-test}-pagination`)
     * dan ringkasan pilihan ikut di baris atas (D-304). Halaman dengan dua tabel berbagi satu paginator tidak memberi prop ini
     * dan memasang `DataTableTopRow` dan `DataTablePagination` sendiri sekali.
     */
    pagination?: { label: string; testId?: string };
    /** Bawaan true; matikan pada tabel kedua bila satu halaman memasang dua tabel dengan urutan bersama. */
    showSortSelect?: boolean;
    /**
     * Bawaan `viewport`: bentuk tabel mulai layar 768px. `container` (D-330): bentuk tabel mulai lebar kolom DataTable
     * (`--container-table`, 29rem) dan baris bawah paginasi selalu dua baris; untuk tabel yang berdampingan dalam kolom
     * (`staff/assistants`). Akar DataTable menjadi `@container`.
     */
    layout?: TableLayout;
    rowProps?: (row: TData) => DataTableRowProps;
};

function DataTableBodyRow<TData extends RowData>({
    row,
    select,
    props = {},
}: {
    row: Row<DataTableFeatures, TData>;
    select: DataTableModel<TData>['select'];
    props?: DataTableRowProps;
}) {
    const rowTestId = props['data-test'];

    return (
        <TableRow
            {...props}
            className={cn(select && SELECTABLE_ROW_CLASS, props.className)}
        >
            {select && (
                <SelectCell
                    row={row}
                    rowSelection={select.rowSelection}
                    label={select.getRowLabel(row.original)}
                />
            )}
            {row.getAllCells().map((cell) => {
                const { meta } = cell.column.columnDef;

                return (
                    <TableCell
                        key={cell.id}
                        data-test={
                            meta?.testId && rowTestId
                                ? `${rowTestId}-${meta.testId}`
                                : undefined
                        }
                        className={meta?.cell}
                    >
                        <FlexRender cell={cell} />
                    </TableCell>
                );
            })}
        </TableRow>
    );
}

/** Ringkasan "n dari m baris dipilih" (bukan live region, D-158); dipakai juga halaman yang memasang paginasi sendiri. */
export function DataTableSelectionSummary({
    selected,
    total,
    'data-test': testId,
}: {
    selected: number;
    total: number;
    'data-test'?: string;
}) {
    return (
        <p
            data-test={testId}
            className="text-sm text-muted-foreground tabular-nums"
        >
            {selectionSummary(selected, total)}
        </p>
    );
}

/**
 * Baris atas tabel (D-304): "Urutkan menurut" (hanya ponsel; komponennya sendiri `md:hidden`) dan ringkasan pilihan.
 * Tidak dirender bila tidak ada isi; tanpa ringkasan baris ini disembunyikan mulai md agar tidak memakan jarak kosong.
 */
export function DataTableTopRow<TData extends RowData>({
    table,
    summary,
    showSortSelect = true,
}: {
    table: DataTableModel<TData>;
    /** Ringkasan "n dari m baris dipilih" (`DataTableSelectionSummary`); kosong bila tabel tanpa kotak pilih. */
    summary?: ReactNode;
    showSortSelect?: boolean;
}) {
    const layout = useTableLayout();

    if (!showSortSelect && !summary) {
        return null;
    }

    return (
        <div
            data-slot="data-table-top"
            className={cn(
                'flex flex-col gap-3 empty:hidden',
                TOP_ROW_CLASS[layout],
                !summary && TOP_ROW_NO_SUMMARY_CLASS[layout],
            )}
        >
            {showSortSelect && <DataTableSortSelect table={table} />}
            {summary}
        </div>
    );
}

function DataTableContent<TData extends RowData>({
    table,
    'data-test': testId,
    emptyState,
    pagination,
    showSortSelect = true,
    layout,
    rowProps,
}: DataTableProps<TData>) {
    const { instance, select, paginator } = table;
    const rows = instance.getRowModel().rows;
    const hasRows = rows.length > 0;
    const withPagination = paginator !== undefined && pagination !== undefined;
    // Ringkasan pilihan tampil sekali: di baris atas bila daftar berpaginasi (halaman yang memasang baris atas sendiri
    // memberi ringkasannya lewat `DataTableTopRow summary`), atau sendiri di bawah tabel bila tanpa paginator (antrean).
    const selectionText = select && hasRows && (
        <DataTableSelectionSummary
            data-test={`${testId}-selection`}
            selected={rows.filter((row) => select.rowSelection[row.id]).length}
            total={rows.length}
        />
    );

    return (
        <div
            className={cn('space-y-3', layout === 'container' && '@container')}
        >
            {withPagination ? (
                <DataTableTopRow
                    table={table}
                    summary={selectionText || undefined}
                    showSortSelect={showSortSelect && hasRows}
                />
            ) : (
                showSortSelect &&
                hasRows && <DataTableSortSelect table={table} />
            )}
            <Table data-test={testId}>
                <TableHeader>
                    {instance.getHeaderGroups().map((group) => (
                        <TableRow
                            key={group.id}
                            variant="head"
                            className={cn(select && SELECTABLE_ROW_CLASS)}
                        >
                            {select && (
                                <SelectHeadCell
                                    rows={rows}
                                    rowSelection={select.rowSelection}
                                    onToggleAll={(checked) =>
                                        instance.toggleAllRowsSelected(checked)
                                    }
                                />
                            )}
                            {group.headers.map((header) => (
                                <DataTableHeadCell
                                    key={header.id}
                                    header={header}
                                    sort={table.sort}
                                    onSort={table.sortBy}
                                />
                            ))}
                        </TableRow>
                    ))}
                </TableHeader>
                <TableBody>
                    {!hasRows && (
                        <TableEmpty
                            columnCount={
                                instance.getAllLeafColumns().length +
                                (select ? 1 : 0)
                            }
                        >
                            {emptyState}
                        </TableEmpty>
                    )}
                    {rows.map((row) => (
                        <DataTableBodyRow
                            key={row.id}
                            row={row}
                            select={select}
                            props={rowProps?.(row.original)}
                        />
                    ))}
                </TableBody>
            </Table>
            {withPagination && (
                <DataTablePagination
                    table={table}
                    label={pagination.label}
                    data-test={pagination.testId ?? `${testId}-pagination`}
                />
            )}
            {!paginator && selectionText}
        </div>
    );
}

/**
 * Data Table (D-265): urut kolom, pilih baris, dan paginasi server di atas `ui/table` (daftar dua baris di ponsel).
 * Data, urutan, dan halaman berasal dari server; lihat `useDataTable`. `layout` (D-330) menentukan patokan lebar bentuk
 * tabel untuk seluruh bagian yang ikut menyesuaikan diri.
 */
export function DataTable<TData extends RowData>(props: DataTableProps<TData>) {
    return (
        <TableLayoutProvider value={props.layout ?? 'viewport'}>
            <DataTableContent {...props} />
        </TableLayoutProvider>
    );
}
