import { OpenRequestProvider } from '@/components/delegations/delegation-actions-context';
import type { OpenRequestTrigger } from '@/components/delegations/delegation-actions-context';
import { REQUEST_KEYS } from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { doctorRequestColumns } from '@/components/delegations/delegation-request-columns';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Seksi "Permintaan" dokter (design/06 §4, design/04 §7.1, teks D-174; D-265): Data Table dengan urut kolom (asisten, cabang,
 * berlaku sampai), paginasi `requests_page`. Nama asisten = tombol pembuka sheet detail; klik baris juga
 * membukanya (pola approval-table D-122); di bentuk tabel (D-332) Field, Cabang, dan Alasan disembunyikan dan tombol "Detail"
 * membuka sheet yang sama. Tanpa Setujui per baris: keputusan diambil di sheet setelah alasan dibaca. Kosong tanpa cari =
 * "Belum ada permintaan delegasi." (seksi selalu tampil, mengganti D-174 (a)).
 */
export function DelegationRequestTable({
    requests,
    onOpen,
    isFiltered,
}: {
    requests: Paginated<DelegationRequest>;
    onOpen: (id: number, trigger?: OpenRequestTrigger) => void;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: doctorRequestColumns,
        rows: requests.data,
        paginator: requests,
        getRowId: (request) => String(request.id),
        url: index().url,
        keys: REQUEST_KEYS,
        selectable: false,
    });

    return (
        <OpenRequestProvider value={onOpen}>
            <DataTable
                table={table}
                layout="container"
                data-test="delegation-request-table"
                emptyState={
                    <p data-test="delegation-request-empty">
                        {isFiltered
                            ? 'Tidak ada permintaan yang cocok. Periksa kata kunci.'
                            : 'Belum ada permintaan delegasi.'}
                    </p>
                }
                pagination={{ label: 'Halaman daftar permintaan delegasi' }}
                rowProps={(request) => ({
                    'data-test': `delegation-request-${request.id}`,
                    interactive: true,
                    className: 'gap-y-2',
                    onClick: (event) => {
                        // Klik tombol nama diurus tombolnya sendiri.
                        if (!(event.target as HTMLElement).closest('button')) {
                            onOpen(request.id);
                        }
                    },
                })}
            />
        </OpenRequestProvider>
    );
}
