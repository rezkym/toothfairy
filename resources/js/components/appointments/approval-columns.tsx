import { TriangleAlert } from 'lucide-react';
import {
    canApprove,
    sessionPracticeText,
} from '@/components/appointments/approval-options';
import type { Approval } from '@/components/appointments/approval-options';
import { useApprovalRow } from '@/components/appointments/approval-row-context';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { RowOpenButton } from '@/components/row-open-button';
import {
    appointmentStatusTone,
    formatSessionDate,
    formatSessionTime,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTimeWithZone } from '@/lib/format-date';

function ApprovalPatientCell({ approval }: { approval: Approval }) {
    const { onOpen } = useApprovalRow();
    const { patient, original_ended: originalEnded } = approval;

    return (
        <>
            <RowOpenButton
                data-test={`view-approval-${approval.id}`}
                aria-label={`Lihat pendaftaran ${patient.name}`}
                onClick={() => onOpen(approval)}
            >
                {patient.name}
            </RowOpenButton>
            {/* Satu baris di ponsel; mulai md boleh patah di tanda hubung bila tabel sempit (kolom pilih D-265). */}
            <p className="text-sm whitespace-nowrap text-muted-foreground tabular-nums md:whitespace-normal">
                {patient.medical_record_number}
            </p>
            {originalEnded !== null && (
                <p
                    data-test={`approval-original-ended-${approval.id}`}
                    className="mt-1 flex items-start gap-1.5 text-sm text-warning-foreground"
                >
                    <TriangleAlert
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0"
                    />
                    <span className="min-w-0 break-words">
                        {originalEnded.note}
                    </span>
                </p>
            )}
        </>
    );
}

function ApprovalSessionCell({ approval }: { approval: Approval }) {
    const { session } = approval;

    return (
        <>
            <p className="flex flex-wrap gap-x-1 tabular-nums">
                <span className="whitespace-nowrap">
                    {formatSessionDate(
                        session.starts_at,
                        session.branch_timezone,
                    )}{' '}
                    ·
                </span>
                <span className="whitespace-nowrap md:whitespace-normal">
                    {formatSessionTime(session)}
                </span>
            </p>
            <p className="break-words text-muted-foreground">
                {sessionPracticeText(session)}
            </p>
        </>
    );
}

/** Tanggal dan jam tidak dipotong di tengah; di bawah desktop jam turun ke baris 2. */
function ApprovalSubmittedCell({ approval }: { approval: Approval }) {
    const parts = formatDateTimeWithZone(
        approval.created_at,
        approval.session.branch_timezone,
    ).split(', ');

    return (
        <>
            <span className="md:hidden">Diajukan </span>
            {parts.map((part, index) => (
                <span
                    key={part}
                    className="whitespace-nowrap md:block lg:inline"
                >
                    {index < parts.length - 1 ? `${part}, ` : part}
                </span>
            ))}
        </>
    );
}

function ApprovalActionsCell({ approval }: { approval: Approval }) {
    const { processingId, onApprove } = useApprovalRow();

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            aria-label={`Setujui pendaftaran ${approval.patient.name}`}
            data-test={`approve-approval-${approval.id}`}
            disabled={
                !canApprove(approval.session) || processingId === approval.id
            }
            className="h-11 md:h-8"
            onClick={() => onApprove(approval)}
        >
            Setujui
        </Button>
    );
}

const columnHelper = createDataTableColumnHelper<Approval>();

/**
 * Kolom persetujuan (D-265, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, D-122 butir 5), dipakai kedua tabel (prioritas dan lainnya). Id kolom yang
 * dapat diurutkan = whitelist `AppointmentApprovalIndexRequest::listSort()`; Sumber, Status, dan Aksi tidak dapat diurutkan.
 */
export const APPROVAL_COLUMNS = columnHelper.columns([
    columnHelper.accessor((approval) => approval.patient.name, {
        id: 'patient',
        header: 'Pasien',
        enableSorting: true,
        cell: ({ row }) => <ApprovalPatientCell approval={row.original} />,
        meta: { cell: 'col-start-1 row-start-1 min-w-0 md:w-1/4' },
    }),
    columnHelper.accessor('source_label', {
        id: 'source',
        header: 'Sumber',
        meta: {
            cell: 'col-start-1 row-start-2 self-center text-sm text-muted-foreground',
        },
    }),
    columnHelper.accessor((approval) => approval.session.starts_at, {
        id: 'session',
        header: 'Sesi',
        enableSorting: true,
        cell: ({ row }) => <ApprovalSessionCell approval={row.original} />,
        meta: { cell: 'col-span-2 col-start-1 min-w-0 text-sm' },
    }),
    columnHelper.accessor('created_at', {
        id: 'submitted',
        header: 'Diajukan',
        enableSorting: true,
        cell: ({ row }) => <ApprovalSubmittedCell approval={row.original} />,
        meta: {
            cell: 'col-span-2 col-start-1 text-sm text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.accessor('status_label', {
        id: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={appointmentStatusTone(row.original.status)}>
                {row.original.status_label}
            </Badge>
        ),
        meta: { cell: 'col-start-2 row-start-1 text-right md:text-left' },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <ApprovalActionsCell approval={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-start-2 self-center text-right',
        },
    }),
]);
