import { AdminListSection } from '@/components/admin/admin-list-section';
import { BranchActionsProvider } from '@/components/branches/branch-actions-context';
import { branchColumns } from '@/components/branches/branch-columns';
import type { Branch } from '@/components/branches/branch-sheet';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/admin/branches';

/**
 * Daftar cabang `admin/branches` (domains/02-access-organization/ui.md §2.1, SCHED-01, OPS-07; teks D-77, D-255, D-265): kolom cari otomatis dan Data Table
 * berpaginasi (`AdminListSection`) dengan kolom di `branch-columns`. Sheet ubah dimiliki halaman.
 */
export function BranchTable({
    branches,
    q,
    onEdit,
    onOpeningHours,
}: {
    branches: Paginated<Branch>;
    q: string | null;
    onEdit: (id: number) => void;
    onOpeningHours: (id: number) => void;
}) {
    return (
        <BranchActionsProvider value={{ onEdit, onOpeningHours }}>
            <AdminListSection
                id="branch"
                data-test="branch-table"
                noun="cabang"
                search={{
                    label: 'Cari cabang',
                    placeholder: 'Nama atau alamat cabang',
                }}
                url={index.url()}
                q={q}
                list={branches}
                columns={branchColumns}
                getRowId={(branch) => String(branch.id)}
                emptyText="Belum ada cabang. Tambah cabang untuk mulai mengatur dokter dan jadwal."
                paginationLabel="Halaman daftar cabang"
                rowProps={(branch) => ({
                    'data-test': `branch-${branch.id}`,
                    className: 'grid-cols-[minmax(0,1fr)_auto_auto] gap-y-0',
                })}
            />
        </BranchActionsProvider>
    );
}
