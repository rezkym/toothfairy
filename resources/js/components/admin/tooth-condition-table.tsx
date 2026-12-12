import type { ReactNode } from 'react';
import { useToothConditionActions } from '@/components/admin/tooth-condition-actions-context';
import { ToothConditionActionsProvider } from '@/components/admin/tooth-condition-actions-context';
import { ToothConditionColor } from '@/components/admin/tooth-condition-color';
import type { ToothCondition } from '@/components/admin/tooth-condition-sheet';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/tooth-conditions';

function ToothConditionEditCell({ condition }: { condition: ToothCondition }) {
    const { onEdit } = useToothConditionActions();

    return (
        <Button
            type="button"
            variant="ghost"
            aria-label={`Ubah ${condition.label}`}
            data-test={`edit-tooth-condition-${condition.id}`}
            className="h-11 md:h-8"
            onClick={() => onEdit(condition.id)}
        >
            Ubah
        </Button>
    );
}

const columnHelper = createDataTableColumnHelper<ToothCondition>();

/**
 * Kolom tabel kondisi gigi (domains/07-odontogram/ui.md §3.9, D-215; D-265): kode (abu kecil), label, simbol, warna, status. Tanpa urut kolom.
 * Ponsel: daftar empat baris (design/03-layout-navigation.md §6): label + status, kode, simbol, lalu warna.
 */
const toothConditionColumns = columnHelper.columns([
    columnHelper.accessor('code', {
        id: 'code',
        header: 'Kode',
        meta: {
            cell: 'col-start-1 row-start-2 min-w-0 text-xs break-words text-muted-foreground md:whitespace-nowrap',
        },
    }),
    columnHelper.accessor('label', {
        id: 'label',
        header: 'Label',
        cell: ({ row }) => (
            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                {row.original.label}
            </p>
        ),
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.accessor('symbol', {
        id: 'symbol',
        header: 'Simbol',
        cell: ({ row }) => (
            <>
                <span className="text-muted-foreground md:hidden">Simbol:</span>
                {row.original.symbol ?? (
                    <span className="text-muted-foreground">Belum diatur</span>
                )}
            </>
        ),
        meta: {
            cell: 'col-start-1 row-start-3 flex min-w-0 flex-wrap items-center gap-x-1 text-sm break-words md:whitespace-nowrap',
        },
    }),
    columnHelper.accessor('color', {
        id: 'color',
        header: 'Warna',
        cell: ({ row }) => (
            <>
                <span className="text-muted-foreground md:hidden">Warna:</span>
                <ToothConditionColor color={row.original.color} />
            </>
        ),
        meta: {
            cell: 'col-start-1 row-start-4 flex items-center gap-x-1 text-sm',
        },
    }),
    columnHelper.accessor('is_active', {
        id: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={row.original.is_active ? 'success' : 'neutral'}>
                {row.original.is_active ? 'Aktif' : 'Nonaktif'}
            </Badge>
        ),
        meta: { cell: 'col-start-2 row-start-1' },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <ToothConditionEditCell condition={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-4 row-start-1 self-center md:text-right',
        },
    }),
]);

/**
 * Tabel kondisi gigi (domains/07-odontogram/ui.md §3.9, D-215; D-265): Data Table bergaris tanpa kolom cari dan tanpa paginasi, karena daftarnya
 * referensi kecil yang dimuat utuh. Tanpa baris tabel tetap tampil dan `emptyState` berada di satu baris yang menjangkau
 * semua kolom (D-273).
 */
export function ToothConditionTable({
    conditions,
    emptyState,
    onEdit,
}: {
    conditions: ToothCondition[];
    emptyState: ReactNode;
    onEdit: (id: number) => void;
}) {
    const table = useDataTable({
        columns: toothConditionColumns,
        rows: conditions,
        getRowId: (condition) => String(condition.id),
        url: index().url,
        selectable: false,
    });

    return (
        <ToothConditionActionsProvider value={{ onEdit }}>
            <DataTable
                table={table}
                data-test="tooth-condition-table"
                emptyState={emptyState}
                rowProps={(condition) => ({
                    'data-test': `tooth-condition-${condition.id}`,
                    className: 'grid-cols-[minmax(0,1fr)_auto_auto]',
                })}
            />
        </ToothConditionActionsProvider>
    );
}
