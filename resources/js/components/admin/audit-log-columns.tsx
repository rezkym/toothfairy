import { usePage } from '@inertiajs/react';
import { auditLogLabel } from '@/components/admin/audit-log-options';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format-date';

const columnHelper = createDataTableColumnHelper<AuditLogEntry>();

function AuditLogTime({ log }: { log: AuditLogEntry }) {
    const { clinicTimezone } = usePage().props;

    return formatDateTime(log.created_at, clinicTimezone);
}

function AuditLogCauser({ log }: { log: AuditLogEntry }) {
    return log.causer === null ? (
        <span className="text-muted-foreground">Tanpa pengguna (tamu)</span>
    ) : (
        log.causer.name
    );
}

function AuditLogAction({ log }: { log: AuditLogEntry }) {
    return (
        <>
            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                {log.action_label}
            </p>
            <p className="text-sm text-muted-foreground">{log.log_label}</p>
        </>
    );
}

/** Tanpa `onClick`: klik dan Enter naik ke baris, yang membuka sheet (`AuditLogTable`). */
function AuditLogDetailButton({ log }: { log: AuditLogEntry }) {
    const { clinicTimezone } = usePage().props;

    return (
        <Button
            type="button"
            variant="ghost"
            data-test={`audit-log-${log.id}-detail`}
            aria-label={`Lihat detail ${auditLogLabel(log, clinicTimezone)}`}
            className="h-11 md:h-8"
        >
            Detail
        </Button>
    );
}

/**
 * Kolom `admin/audit-log` (domains/10-reports-audit/ui.md §2.2, D-219 a, D-265). `id` kolom yang dapat diurutkan (`time`, `causer`) = whitelist
 * `IndexAuditLogRequest::listSort()`. Penempatan ponsel: baris 1 aksi + Detail, baris 2 objek, baris 3 waktu · pengguna.
 */
export const auditLogColumns = columnHelper.columns([
    columnHelper.accessor('created_at', {
        id: 'time',
        header: 'Waktu',
        enableSorting: true,
        cell: ({ row }) => <AuditLogTime log={row.original} />,
        meta: {
            cell: 'col-start-1 row-start-3 text-sm whitespace-nowrap text-muted-foreground tabular-nums md:text-foreground',
            testId: 'time',
        },
    }),
    columnHelper.accessor((log) => log.causer?.name ?? '', {
        id: 'causer',
        header: 'Pengguna',
        enableSorting: true,
        cell: ({ row }) => <AuditLogCauser log={row.original} />,
        meta: {
            cell: "col-start-2 row-start-3 min-w-0 text-sm break-words text-muted-foreground before:mr-2 before:content-['·'] md:text-foreground md:before:content-none",
            testId: 'causer',
        },
    }),
    columnHelper.display({
        id: 'action',
        header: 'Aksi',
        cell: ({ row }) => <AuditLogAction log={row.original} />,
        meta: {
            cell: 'col-span-2 col-start-1 row-start-1 min-w-0 md:w-1/3',
            testId: 'action',
        },
    }),
    columnHelper.display({
        id: 'subject',
        header: 'Objek',
        cell: ({ row }) =>
            row.original.subject === null
                ? '—'
                : `${row.original.subject.type_label} #${row.original.subject.id}`,
        meta: {
            cell: 'col-span-2 col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums md:text-foreground',
            testId: 'subject',
        },
    }),
    columnHelper.display({
        id: 'detail',
        header: 'Detail',
        cell: ({ row }) => <AuditLogDetailButton log={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-2 row-start-1 md:w-px',
        },
    }),
]);
