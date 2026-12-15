import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { ExpandableText } from '@/components/expandable-text';
import type { Branch } from '@/components/branches/branch-sheet';
import { useBranchActions } from '@/components/branches/branch-actions-context';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

function BranchActionsCell({ branch }: { branch: Branch }) {
    const { onEdit, onOpeningHours } = useBranchActions();

    return (
        <div className="flex flex-col items-stretch gap-1 md:flex-row md:items-center md:justify-end">
            {branch.can_manage_opening_hours && (
                <Button
                    type="button"
                    variant="ghost"
                    aria-label={`Jam buka ${branch.name}`}
                    data-test={`opening-hours-branch-${branch.id}`}
                    className="h-11 md:h-8"
                    onClick={() => onOpeningHours(branch.id)}
                >
                    Jam buka
                </Button>
            )}
            <Button
                type="button"
                variant="ghost"
                aria-label={`Ubah ${branch.name}`}
                data-test={`edit-branch-${branch.id}`}
                className="h-11 md:h-8"
                onClick={() => onEdit(branch.id)}
            >
                Ubah
            </Button>
        </div>
    );
}

const columnHelper = createDataTableColumnHelper<Branch>();

/**
 * Kolom tabel cabang `admin/branches` (domains/02-access-organization/ui.md §2.1, SCHED-01, OPS-07; teks D-77, D-255, D-265): nama, alamat ("Tampilkan
 * selengkapnya" bila panjang), zona waktu, badge Aktif/Nonaktif, dan tombol ghost "Jam buka" (hanya bila `can_manage_opening_hours`, D-621) serta "Ubah". Tanpa urut kolom. Ponsel:
 * daftar dua baris (design/03-layout-navigation.md §6): baris 1 nama + status, baris 2 alamat · zona waktu.
 */
export const branchColumns = columnHelper.columns([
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
    columnHelper.accessor('address', {
        id: 'address',
        header: 'Alamat',
        cell: ({ row }) =>
            row.original.address === null ? (
                '—'
            ) : (
                <div className="md:min-w-48">
                    <ExpandableText>{row.original.address}</ExpandableText>
                </div>
            ),
        meta: {
            cell: 'col-start-1 row-start-2 min-w-0 text-sm text-muted-foreground',
        },
    }),
    columnHelper.accessor('timezone', {
        id: 'timezone',
        header: 'Zona waktu',
        meta: {
            cell: 'col-start-2 row-start-2 text-sm text-muted-foreground',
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
        cell: ({ row }) => <BranchActionsCell branch={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-2 row-start-1 self-center md:text-right',
        },
    }),
]);
