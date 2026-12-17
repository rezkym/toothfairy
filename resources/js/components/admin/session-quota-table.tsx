import { createContext, useContext } from 'react';
import type { ReactNode } from 'react';
import type { SessionQuotaRow } from '@/components/admin/session-quota-types';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format-date';
import { index } from '@/routes/admin/settings';

/** Aksi "Ubah" baris yang dimiliki seksi (dialog); kolom tetap di module scope (D-265). */
const SessionQuotaActionsContext = createContext<
    ((branchId: number) => void) | null
>(null);

function SessionQuotaEditCell({ row }: { row: SessionQuotaRow }) {
    const onEdit = useContext(SessionQuotaActionsContext);

    return (
        <Button
            type="button"
            variant="ghost"
            aria-label={`Ubah kuota ${row.branch_name}`}
            data-test={`edit-session-quota-${row.branch_id}`}
            className="h-11 md:h-8"
            onClick={() => onEdit?.(row.branch_id)}
        >
            Ubah
        </Button>
    );
}

const columnHelper = createDataTableColumnHelper<SessionQuotaRow>();

/**
 * Kolom tabel kuota per cabang (domains/11-admin-settings/ui.md §1.B, §2, D-624, D-760; D-265): Cabang, Kuota awal, Batas maksimal (angka rata kanan,
 * `tabular-nums`, judul satu baris), dan Aksi. Tanpa urut kolom. Keterangan perubahan ("Diubah {nama}, {tanggal jam}" atau "Belum pernah diubah") ada di sel
 * Cabang, di bawah nama; di bentuk tabel kolom Cabang (identitas) `@table:w-full` sehingga kolom lain menyusut ke lebar isinya dan seluruh sisa lebar jatuh ke
 * Cabang (design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, butir Token). Tata letak container (D-330): panel yang lebih sempit dari 35rem
 * menampilkan kartu empat baris dengan aksi di kanan (nama, Kuota awal, Batas maksimal, keterangan), sehingga sel memakai varian `@table:` dan `@max-table:`, bukan
 * `md:`. Di bentuk kartu sel Cabang `@max-table:contents`: nama dan keterangan menjadi anak langsung grid baris dan menempati baris pertama dan keempat.
 */
const sessionQuotaColumns = columnHelper.columns([
    columnHelper.accessor('branch_name', {
        id: 'branch_name',
        header: 'Cabang',
        cell: ({ row }) => (
            <>
                <p className="col-start-1 row-start-1 min-w-0 text-base font-semibold break-words @table:text-sm @table:font-medium">
                    {row.original.branch_name}
                </p>
                <p
                    data-test={`session-quota-updated-${row.original.branch_id}`}
                    className="col-start-1 row-start-4 min-w-0 text-xs break-words text-muted-foreground @table:text-sm"
                >
                    {row.original.updated_by_name !== null &&
                    row.original.updated_at !== null ? (
                        <>
                            Diubah {row.original.updated_by_name},{' '}
                            <span className="@table:whitespace-nowrap">
                                {formatDateTime(
                                    row.original.updated_at,
                                    row.original.timezone,
                                )}
                            </span>
                        </>
                    ) : (
                        'Belum pernah diubah'
                    )}
                </p>
            </>
        ),
        meta: {
            cell: 'min-w-0 @max-table:contents @table:w-full',
        },
    }),
    columnHelper.accessor('initial_capacity', {
        id: 'initial_capacity',
        header: 'Kuota awal',
        cell: ({ row }) => (
            <>
                <span className="text-muted-foreground @table:hidden">
                    Kuota awal:{' '}
                </span>
                {row.original.initial_capacity}
            </>
        ),
        meta: {
            head: 'whitespace-nowrap @table:text-right',
            cell: 'col-start-1 row-start-2 text-sm tabular-nums @table:text-right',
        },
    }),
    columnHelper.accessor('max_capacity', {
        id: 'max_capacity',
        header: 'Batas maksimal',
        cell: ({ row }) => (
            <>
                <span className="text-muted-foreground @table:hidden">
                    Batas maksimal:{' '}
                </span>
                {row.original.max_capacity}
            </>
        ),
        meta: {
            head: 'whitespace-nowrap @table:text-right',
            cell: 'col-start-1 row-start-3 text-sm tabular-nums @table:text-right',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <SessionQuotaEditCell row={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-span-4 row-start-1 self-center @table:text-right',
        },
    }),
]);

/**
 * Tabel kuota per cabang (D-624, domains/11-admin-settings/ui.md §1.B): Data Table bergaris tanpa kolom cari dan tanpa paginasi, karena
 * daftar cabang kecil dan dimuat utuh (pola `ToothConditionTable`). Tata letak container seperti `AssistantTable`, karena panel berbagi baris dengan
 * label seksi dan lebarnya jauh di bawah lebar layar (D-330).
 */
export function SessionQuotaTable({
    rows,
    emptyState,
    onEdit,
}: {
    rows: SessionQuotaRow[];
    emptyState: ReactNode;
    onEdit: (branchId: number) => void;
}) {
    const table = useDataTable({
        columns: sessionQuotaColumns,
        rows,
        getRowId: (row) => String(row.branch_id),
        url: index().url,
        selectable: false,
    });

    return (
        <SessionQuotaActionsContext.Provider value={onEdit}>
            <DataTable
                table={table}
                layout="container"
                data-test="session-quota-table"
                emptyState={emptyState}
                rowProps={(row) => ({
                    'data-test': `session-quota-row-${row.branch_id}`,
                    className: 'grid-cols-[minmax(0,1fr)_auto]',
                })}
            />
        </SessionQuotaActionsContext.Provider>
    );
}
