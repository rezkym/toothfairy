import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { auditLogColumns } from '@/components/admin/audit-log-columns';
import { auditLogLabel } from '@/components/admin/audit-log-options';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/admin/audit-log';

/** Kolom grid keempat (`auto`) untuk kotak pilih baris di ponsel (D-265); kolom 1–3 tetap milik `audit-log-columns`. */
const ROW_CLASS = 'grid-cols-[auto_minmax(0,1fr)_auto_auto] gap-x-2';

/**
 * Tabel audit log `admin/audit-log` (design/06 §5, D-219 a, D-265): Data Table dengan urut Waktu dan Pengguna di server, pilih
 * baris, dan paginasi server; kolom di `audit-log-columns`. Klik baris (juga tombol "Detail" di dalamnya) membuka sheet milik
 * halaman; kotak pilih baris tidak membuka baris. Di ponsel menjadi daftar (design/03 §6).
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
    const { clinicTimezone } = usePage().props;
    const table = useDataTable({
        columns: auditLogColumns,
        rows: logs.data,
        paginator: logs,
        getRowId: (log) => String(log.id),
        url: index.url(),
        getRowLabel: (log) => auditLogLabel(log, clinicTimezone),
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
