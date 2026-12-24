import type { ReactNode } from 'react';
import {
    TreatmentActionsProvider,
    useTreatmentActions,
} from '@/components/admin/treatment-actions-context';
import type { Treatment } from '@/components/admin/treatment-sheet';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/treatments';

const ORIGIN_LABELS: Record<Treatment['origin'], string> = {
    built_in: 'Bawaan',
    superadmin: 'Tambahan Superadmin',
    branch: 'Tambahan cabang',
};

function TreatmentEditCell({ treatment }: { treatment: Treatment }) {
    const { onEdit } = useTreatmentActions();

    if (!treatment.can_update) {
        return null;
    }

    return (
        <Button
            type="button"
            variant="ghost"
            aria-label={`Ubah ${treatment.name}`}
            data-test={`edit-treatment-${treatment.id}`}
            className="h-11 max-md:px-3 md:h-8"
            onClick={() => onEdit(treatment.id)}
        >
            Ubah
        </Button>
    );
}

const columnHelper = createDataTableColumnHelper<Treatment>();

/** Kolom bank tindakan (domains/06-clinical-records/ui.md §7.2). Ponsel: daftar tiga baris. */
const treatmentColumns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Nama',
        cell: ({ row }) => (
            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                {row.original.name}
            </p>
        ),
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.accessor('origin', {
        id: 'origin',
        header: 'Asal',
        cell: ({ row }) => (
            <span className="text-muted-foreground">
                {ORIGIN_LABELS[row.original.origin]}
            </span>
        ),
        meta: { cell: 'col-start-1 row-start-2 min-w-0 text-sm' },
    }),
    columnHelper.accessor('branch', {
        id: 'branch',
        header: 'Berlaku di',
        cell: ({ row }) => (
            <>
                <span className="text-muted-foreground md:hidden">
                    Berlaku di:
                </span>
                {row.original.branch?.name ?? 'Semua cabang'}
            </>
        ),
        meta: {
            cell: 'col-start-1 row-start-3 flex min-w-0 flex-wrap items-center gap-x-1 text-sm break-words',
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
        cell: ({ row }) => <TreatmentEditCell treatment={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-3 row-start-1 self-center md:text-right',
        },
    }),
]);

/** Daftar bank tindakan utuh (domains/06-clinical-records/ui.md §7.1): tanpa cari, urut, paginasi, dan pilih baris. */
export function TreatmentTable({
    treatments,
    emptyState,
    onEdit,
}: {
    treatments: Treatment[];
    emptyState: ReactNode;
    onEdit: (id: number) => void;
}) {
    const table = useDataTable({
        columns: treatmentColumns,
        rows: treatments,
        getRowId: (treatment) => String(treatment.id),
        url: index().url,
        selectable: false,
    });

    // Tiap baris ponsel adalah grid sendiri: tanpa lebar tetap, badge baris tanpa tombol bergeser ke tepi kanan.
    const columns = treatments.some((treatment) => treatment.can_update)
        ? 'grid-cols-[minmax(0,1fr)_auto_--spacing(16)]'
        : 'grid-cols-[minmax(0,1fr)_auto_auto]';

    return (
        <TreatmentActionsProvider value={{ onEdit }}>
            <DataTable
                table={table}
                data-test="treatment-table"
                emptyState={emptyState}
                rowProps={(treatment) => ({
                    'data-test': `treatment-${treatment.id}`,
                    className: columns,
                })}
            />
        </TreatmentActionsProvider>
    );
}
