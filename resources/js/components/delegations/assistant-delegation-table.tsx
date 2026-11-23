import { assistantDelegationColumns } from '@/components/delegations/delegation-columns';
import { MY_DELEGATION_KEYS } from '@/components/delegations/delegation-options';
import type { AssistantDelegation } from '@/components/delegations/delegation-options';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Tabel delegasi milik asisten (design/06 §4, D-173, D-174; D-265): kolom "Dokter" menggantikan "Asisten", urut kolom (dokter,
 * cabang, berlaku sampai), pilih baris, paginasi `my_delegations_page`; tanpa "Cabut" dan tanpa kolom aksi.
 */
export function AssistantDelegationTable({
    delegations,
    isFiltered,
}: {
    delegations: Paginated<AssistantDelegation>;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: assistantDelegationColumns,
        rows: delegations.data,
        paginator: delegations,
        getRowId: (delegation) => String(delegation.id),
        url: index().url,
        keys: MY_DELEGATION_KEYS,
        getRowLabel: (delegation) => `delegasi ${delegation.doctor_name}`,
    });

    return (
        <DataTable
            table={table}
            data-test="delegation-table"
            emptyState={
                <p
                    data-test="delegation-empty"
                    className="text-sm text-muted-foreground"
                >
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
    );
}
