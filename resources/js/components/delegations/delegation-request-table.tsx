import { OpenRequestProvider } from '@/components/delegations/delegation-actions-context';
import { REQUEST_KEYS } from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { doctorRequestColumns } from '@/components/delegations/delegation-request-columns';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Seksi "Permintaan" dokter (design/06 §4, design/04 §7.1, teks D-174; D-265): Data Table dengan urut kolom (asisten, cabang,
 * berlaku sampai), pilih baris, paginasi `requests_page`. Nama asisten = tombol pembuka sheet detail; klik baris juga
 * membukanya (pola approval-table D-122). Tanpa Setujui per baris: keputusan diambil di sheet setelah alasan dibaca.
 */
export function DelegationRequestTable({
    requests,
    onOpen,
}: {
    requests: Paginated<DelegationRequest>;
    onOpen: (id: number) => void;
}) {
    const table = useDataTable({
        columns: doctorRequestColumns,
        rows: requests.data,
        paginator: requests,
        getRowId: (request) => String(request.id),
        url: index().url,
        keys: REQUEST_KEYS,
        getRowLabel: (request) => `permintaan ${request.assistant_name}`,
    });

    return (
        <OpenRequestProvider value={onOpen}>
            <DataTable
                table={table}
                data-test="delegation-request-table"
                emptyState={
                    <p
                        data-test="delegation-request-empty"
                        className="text-sm text-muted-foreground"
                    >
                        Tidak ada permintaan yang cocok. Periksa kata kunci.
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
