import type { MouseEvent, ReactNode } from 'react';
import { APPROVAL_COLUMNS } from '@/components/appointments/approval-columns';
import type { Approval } from '@/components/appointments/approval-options';
import { ApprovalRowContext } from '@/components/appointments/approval-row-context';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/approvals';

/**
 * Model Data Table persetujuan; dibuat halaman (bukan tabelnya) agar pilihan kedua tabel dapat digabung untuk aksi
 * massal. Kedua tabel menerima paginator halaman yang sama; satu `DataTablePagination` di bawah keduanya.
 */
export function useApprovalTable(
    approvals: Approval[],
    paginator?: Pick<Paginated<Approval>, 'meta' | 'links'>,
) {
    return useDataTable({
        columns: APPROVAL_COLUMNS,
        rows: approvals,
        paginator,
        getRowId: (approval) => String(approval.id),
        getRowLabel: (approval) => approval.patient.name,
        url: index().url,
    });
}

/**
 * Tabel persetujuan = Data Table (D-265; design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, domains/04-booking/ui.md §2.5, D-122 butir 5). Halaman memasang dua tabel
 * (prioritas dan lainnya) dengan kolom yang sama dan urutan dari URL yang sama; pilihan baris terpisah per tabel dan
 * digabung halaman untuk aksi massal (D-271). Klik
 * baris atau nama pasien (tombol, untuk keyboard) membuka sheet detail; kotak pilih dan tombol di dalam baris tidak.
 * Ponsel: daftar dua baris (design/03-layout-navigation.md §6).
 */
export function ApprovalTable({
    testId,
    table,
    processingId,
    onOpen,
    onApprove,
    showSortSelect,
    emptyState,
}: {
    testId: string;
    table: DataTableModel<Approval>;
    processingId: number | null;
    onOpen: (approval: Approval) => void;
    onApprove: (approval: Approval) => void;
    /** Bawaan true; tabel kedua mematikannya agar "Urutkan menurut" di ponsel tampil sekali. */
    showSortSelect?: boolean;
    /** Pesan di baris kosong (D-273); hanya tampil di tabel yang tidak punya baris. */
    emptyState?: ReactNode;
}) {
    return (
        <ApprovalRowContext.Provider
            value={{ processingId, onOpen, onApprove }}
        >
            <DataTable
                table={table}
                data-test={testId}
                emptyState={emptyState}
                showSortSelect={showSortSelect}
                rowProps={(approval) => ({
                    'data-test': `approval-${approval.id}`,
                    interactive: true,
                    onClick: (event: MouseEvent) => {
                        if (!(event.target as HTMLElement).closest('button')) {
                            onOpen(approval);
                        }
                    },
                })}
            />
        </ApprovalRowContext.Provider>
    );
}
