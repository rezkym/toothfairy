import { DelegationDetailProvider } from '@/components/delegations/delegation-actions-context';
import { assistantDelegationColumns } from '@/components/delegations/delegation-columns';
import { MY_DELEGATION_KEYS } from '@/components/delegations/delegation-options';
import type { AssistantDelegation } from '@/components/delegations/delegation-options';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Tabel delegasi milik asisten (design/06 §4, D-173, D-174; D-265): kolom "Dokter" menggantikan "Asisten", urut kolom (dokter,
 * cabang, berlaku sampai), paginasi `my_delegations_page`; tanpa "Cabut". Di bentuk tabel (D-332) Field dan Cabang
 * disembunyikan dan kolom "Aksi" berisi tombol "Detail" → `onDetail`.
 */
export function AssistantDelegationTable({
    delegations,
    onDetail,
    isFiltered,
}: {
    delegations: Paginated<AssistantDelegation>;
    onDetail: (id: number) => void;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: assistantDelegationColumns,
        rows: delegations.data,
        paginator: delegations,
        getRowId: (delegation) => String(delegation.id),
        url: index().url,
        keys: MY_DELEGATION_KEYS,
        selectable: false,
    });

    return (
        <DelegationDetailProvider value={onDetail}>
            <DataTable
                table={table}
                layout="container"
                data-test="delegation-table"
                emptyState={
                    <p data-test="delegation-empty">
                        {isFiltered
                            ? 'Tidak ada delegasi yang cocok. Periksa kata kunci.'
                            : 'Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu.'}
                    </p>
                }
                pagination={{ label: 'Halaman daftar delegasi' }}
                rowProps={(delegation) => ({
                    'data-test': `delegation-${delegation.id}`,
                    className: 'gap-y-2',
                })}
            />
        </DelegationDetailProvider>
    );
}
