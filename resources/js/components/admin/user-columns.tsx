import {
    UserLastLoginCell,
    UserMenuCell,
    UserRolesCell,
    UserStatusCell,
} from '@/components/admin/user-cells';
import type { AdminUser } from '@/components/admin/user-options';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { formatPhone } from '@/lib/format-phone';

const columnHelper = createDataTableColumnHelper<AdminUser>();

/**
 * Kolom tabel pengguna `admin/users` (domains/02-access-organization/ui.md §2.3, teks D-81; D-265): nama, nomor HP, role (chip), badge `AccountStatus`,
 * login terakhir, dan menu baris. Tanpa urut kolom. Ponsel: baris 1 nama + status + menu, baris 2 nomor HP + role, baris 3
 * login terakhir.
 */
export const userColumns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Nama',
        meta: {
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium',
        },
    }),
    columnHelper.accessor('phone', {
        id: 'phone',
        header: 'Nomor HP',
        cell: ({ row }) => formatPhone(row.original.phone),
        meta: {
            testId: 'phone',
            cell: 'col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums md:text-foreground',
        },
    }),
    columnHelper.display({
        id: 'roles',
        header: 'Role',
        cell: ({ row }) => <UserRolesCell user={row.original} />,
        meta: {
            testId: 'roles',
            cell: 'col-start-2 row-start-2 max-w-40 min-w-0 md:max-w-none',
        },
    }),
    columnHelper.display({
        id: 'status',
        header: 'Status',
        cell: ({ row }) => <UserStatusCell user={row.original} />,
        meta: {
            testId: 'status',
            cell: 'col-start-2 row-start-1 text-right md:text-left',
        },
    }),
    columnHelper.display({
        id: 'last_login',
        header: 'Login terakhir',
        cell: ({ row }) => <UserLastLoginCell user={row.original} />,
        meta: {
            testId: 'last-login',
            cell: 'col-span-3 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <UserMenuCell user={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-2 row-start-1 md:w-px',
        },
    }),
]);
