import {
    DelegationDetailProvider,
    RevokeDelegationProvider,
} from '@/components/delegations/delegation-actions-context';
import { doctorDelegationColumns } from '@/components/delegations/delegation-columns';
import { DELEGATION_KEYS } from '@/components/delegations/delegation-options';
import type { Delegation } from '@/components/delegations/delegation-options';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Tabel delegasi dokter (design/06 §4, design/04 §7.1, teks D-171; D-265): Data Table dengan urut kolom (asisten, cabang,
 * berlaku sampai), paginasi `delegations_page`, dan "Cabut" per baris yang belum Dicabut (D-170); dialognya
 * diurus halaman lewat `onRevoke`. Bentuk mengikuti lebar kolom (layout container, D-332): kolom sempit = daftar baris (pola
 * `staff/assistants/index`, D-84); kolom ≥ 35rem = tabel tanpa Field dan Cabang, dengan tombol "Detail" → `onDetail`.
 */
export function DelegationTable({
    delegations,
    onRevoke,
    onDetail,
    isFiltered,
}: {
    delegations: Paginated<Delegation>;
    onRevoke: (id: number) => void;
    onDetail: (id: number) => void;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: doctorDelegationColumns,
        rows: delegations.data,
        paginator: delegations,
        getRowId: (delegation) => String(delegation.id),
        url: index().url,
        keys: DELEGATION_KEYS,
        selectable: false,
    });

    return (
        <RevokeDelegationProvider value={onRevoke}>
            <DelegationDetailProvider value={onDetail}>
                <DataTable
                    table={table}
                    layout="container"
                    data-test="delegation-table"
                    emptyState={
                        <p data-test="delegation-empty">
                            {isFiltered
                                ? 'Tidak ada delegasi yang cocok. Periksa kata kunci.'
                                : 'Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu.'}
                        </p>
                    }
                    pagination={{ label: 'Halaman daftar delegasi' }}
                    rowProps={(delegation) => ({
                        'data-test': `delegation-${delegation.id}`,
                        className: 'gap-y-2',
                    })}
                />
            </DelegationDetailProvider>
        </RevokeDelegationProvider>
    );
}
