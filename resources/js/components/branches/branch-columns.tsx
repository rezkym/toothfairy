import { EllipsisVertical } from 'lucide-react';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { ExpandableText } from '@/components/expandable-text';
import type { Branch } from '@/components/branches/branch-sheet';
import { useBranchActions } from '@/components/branches/branch-actions-context';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

function BranchActionsCell({ branch }: { branch: Branch }) {
    const { onEdit, onOpeningHours } = useBranchActions();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Menu ${branch.name}`}
                    data-test={`branch-${branch.id}-menu`}
                    className="size-11 md:size-8"
                >
                    <EllipsisVertical aria-hidden className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem
                    data-test={`edit-branch-${branch.id}`}
                    className={MENU_ITEM}
                    onSelect={() => onEdit(branch.id)}
                >
                    Ubah
                </DropdownMenuItem>
                {branch.can_manage_opening_hours && (
                    <DropdownMenuItem
                        data-test={`opening-hours-branch-${branch.id}`}
                        className={MENU_ITEM}
                        onSelect={() => onOpeningHours(branch.id)}
                    >
                        Jam buka
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

const columnHelper = createDataTableColumnHelper<Branch>();

/**
 * Kolom tabel cabang `admin/branches` (domains/02-access-organization/ui.md §2.1, SCHED-01, OPS-07; teks D-77, D-255, D-265): nama, alamat ("Tampilkan
 * selengkapnya" bila panjang), zona waktu, badge Aktif/Nonaktif, dan satu menu titik tiga "Menu {nama cabang}" (pola `DoctorRowMenu`) berisi "Ubah" serta "Jam buka" (hanya bila `can_manage_opening_hours`, D-621). Tanpa urut kolom. Ponsel:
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
                <ExpandableText>{row.original.address}</ExpandableText>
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
            cell: 'col-start-3 row-span-2 row-start-1 self-center md:w-px',
        },
    }),
]);
