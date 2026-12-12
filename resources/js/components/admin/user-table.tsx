import type { ReactNode } from 'react';
import { UserActionsProvider } from '@/components/admin/user-actions-context';
import type { UserActions } from '@/components/admin/user-actions-context';
import { userColumns } from '@/components/admin/user-columns';
import type { AdminUser } from '@/components/admin/user-options';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/admin/users';

/**
 * Tabel pengguna `admin/users` (domains/02-access-organization/ui.md §2.3, teks D-81; menu D-205, D-214 b; D-265): Data Table dengan paginasi server
 * (`page`, `per_page`), tanpa urut kolom dan tanpa kotak pilih. Menu dan kolom di `user-columns`/`user-cells`; dialog dan
 * sheet-nya dimiliki halaman. Tanpa baris tabel tetap tampil dan `emptyState` (kalimat kosong halaman) berada di satu baris
 * yang menjangkau semua kolom (D-273).
 */
export function UserTable({
    users,
    emptyState,
    ...actions
}: UserActions & {
    users: Paginated<AdminUser>;
    emptyState: ReactNode;
}) {
    const table = useDataTable({
        columns: userColumns,
        rows: users.data,
        paginator: users,
        getRowId: (user) => String(user.id),
        url: index().url,
        selectable: false,
    });

    return (
        <UserActionsProvider value={actions}>
            <DataTable
                table={table}
                data-test="user-table"
                emptyState={emptyState}
                pagination={{
                    label: 'Halaman daftar pengguna',
                    testId: 'user-pagination',
                }}
                rowProps={(user) => ({
                    'data-test': `user-${user.id}`,
                    className: 'grid-cols-[minmax(0,1fr)_auto_auto]',
                })}
            />
        </UserActionsProvider>
    );
}
