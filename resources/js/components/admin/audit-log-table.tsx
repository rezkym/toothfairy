import type { ReactNode } from 'react';
import { auditLogColumns } from '@/components/admin/audit-log-columns';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/admin/audit-log';

/** Tiga kolom grid ponsel milik `audit-log-columns`: waktu, pengguna (lebar sisa), tombol Detail. */
const ROW_CLASS = 'grid-cols-[auto_minmax(0,1fr)_auto] gap-x-2';

/**
 * Tabel audit log `admin/audit-log` (domains/10-reports-audit/ui.md §2.2, D-219 a, D-265): Data Table dengan urut Waktu dan Pengguna di server dan
 * paginasi server (tanpa kotak pilih, D-271 (4)); kolom di `audit-log-columns`. Klik baris (juga tombol "Detail" di dalamnya) membuka sheet milik
 * halaman. Di ponsel menjadi daftar (design/03-layout-navigation.md §6).
 */
export function AuditLogTable({
    logs,
    onOpen,
    emptyState,
}: {
    logs: Paginated<AuditLogEntry>;
    onOpen: (log: AuditLogEntry) => void;
    emptyState: ReactNode;
}) {
    const table = useDataTable({
        columns: auditLogColumns,
        rows: logs.data,
        paginator: logs,
        getRowId: (log) => String(log.id),
        url: index.url(),
        selectable: false,
    });

    return (
        <DataTable
            table={table}
            data-test="audit-log-table"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman daftar catatan audit',
                testId: 'audit-log-pagination',
            }}
            rowProps={(log) => ({
                'data-test': `audit-log-${log.id}`,
                interactive: true,
                className: ROW_CLASS,
                onClick: () => onOpen(log),
            })}
        />
    );
}
