import type { MouseEvent } from 'react';
import { APPROVAL_COLUMNS } from '@/components/appointments/approval-columns';
import type { Approval } from '@/components/appointments/approval-options';
import { ApprovalRowContext } from '@/components/appointments/approval-row-context';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import { index } from '@/routes/staff/approvals';

/**
 * Tabel persetujuan = Data Table (D-265; design/04 §7.1, design/06 §4, D-122 butir 5). Halaman memasang dua tabel
 * (prioritas dan lainnya) dengan kolom yang sama dan urutan dari URL yang sama; pilihan baris terpisah per tabel. Klik
 * baris atau nama pasien (tombol, untuk keyboard) membuka sheet detail; kotak pilih dan tombol di dalam baris tidak.
 * Ponsel: daftar dua baris (design/03 §6).
 */
export function ApprovalTable({
    testId,
    approvals,
    processingId,
    onOpen,
    onApprove,
    showSortSelect,
}: {
    testId: string;
    approvals: Approval[];
    processingId: number | null;
    onOpen: (approval: Approval) => void;
    onApprove: (approval: Approval) => void;
    /** Bawaan true; tabel kedua mematikannya agar "Urutkan menurut" di ponsel tampil sekali. */
    showSortSelect?: boolean;
}) {
    const table = useDataTable({
        columns: APPROVAL_COLUMNS,
        rows: approvals,
        getRowId: (approval) => String(approval.id),
        getRowLabel: (approval) => approval.patient.name,
        url: index().url,
    });

    return (
        <ApprovalRowContext.Provider
            value={{ processingId, onOpen, onApprove }}
        >
            <DataTable
                table={table}
                data-test={testId}
                emptyState={null}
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
