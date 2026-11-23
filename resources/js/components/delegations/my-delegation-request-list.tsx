import { MY_REQUEST_KEYS } from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { myRequestColumns } from '@/components/delegations/delegation-request-columns';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Daftar permintaan delegasi milik asisten (design/06 §4: status, catatan penolakan; teks D-174; D-265): Data Table dengan
 * urut kolom (dokter, cabang, berlaku sampai), pilih baris, paginasi `my_requests_page`. Permintaan Ditolak menampilkan
 * "Catatan penolakan: …" di bawah nama dokter.
 */
export function MyDelegationRequestList({
    requests,
    isFiltered = false,
}: {
    requests: Paginated<DelegationRequest>;
    isFiltered?: boolean;
}) {
    const table = useDataTable({
        columns: myRequestColumns,
        rows: requests.data,
        paginator: requests,
        getRowId: (request) => String(request.id),
        url: index().url,
        keys: MY_REQUEST_KEYS,
        getRowLabel: (request) => `permintaan ${request.doctor_name}`,
    });

    return (
        <DataTable
            table={table}
            data-test="my-delegation-request-table"
            emptyState={
                <p
                    data-test="my-delegation-request-empty"
                    className="text-sm text-muted-foreground"
                >
                    {isFiltered
                        ? 'Tidak ada permintaan yang cocok. Periksa kata kunci.'
                        : 'Belum ada permintaan delegasi.'}
                </p>
            }
            pagination={{ label: 'Halaman daftar permintaan saya' }}
            rowProps={(request) => ({
                'data-test': `my-delegation-request-${request.id}`,
                className: 'gap-y-2',
            })}
        />
    );
}
