import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { LateRecommendation } from '@/components/queue/late-recommendation';
import { QUEUE_ACTIONS, queueTimeText } from '@/components/queue/queue-options';
import type { QueueAppointment } from '@/components/queue/queue-options';
import { useQueueRow } from '@/components/queue/queue-row-context';
import { QueueRowMenu } from '@/components/queue/queue-row-menu';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

function QueueNumberCell({ appointment }: { appointment: QueueAppointment }) {
    return (
        <span
            data-test={`queue-number-${appointment.id}`}
            className="text-2xl font-bold tabular-nums"
        >
            {appointment.queue_number}
        </span>
    );
}

function QueuePatientCell({ appointment }: { appointment: QueueAppointment }) {
    const { onMarkNoShow } = useQueueRow();
    const name = appointment.patient_name;

    return (
        <>
            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                {name}
            </p>
            <p className="text-sm text-muted-foreground tabular-nums md:whitespace-nowrap">
                No. RM{' '}
                <span className="whitespace-nowrap">
                    {appointment.medical_record_number}
                </span>
            </p>
            {appointment.status === 'late' && (
                <div className="mt-2">
                    <LateRecommendation
                        appointmentId={appointment.id}
                        patientName={name}
                        onMarkNoShow={
                            onMarkNoShow && (() => onMarkNoShow(appointment))
                        }
                    />
                </div>
            )}
        </>
    );
}

function QueueTimeCell({ appointment }: { appointment: QueueAppointment }) {
    const { timeZone } = useQueueRow();

    return (
        <span
            data-test={`queue-time-${appointment.id}`}
            className="md:whitespace-nowrap"
        >
            {queueTimeText(appointment, timeZone)}
        </span>
    );
}

/** Aksi utama per status (`outline` sm, hanya bila `actions.*` dari server true) + menu titik tiga. */
function QueueActionsCell({ appointment }: { appointment: QueueAppointment }) {
    const { processing, onAction } = useQueueRow();
    const action = QUEUE_ACTIONS.find(({ key }) => appointment.actions[key]);

    return (
        <div className="flex items-center justify-end gap-2">
            {action && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={action.ariaLabel(appointment.patient_name)}
                    data-test={`queue-action-${appointment.id}`}
                    disabled={processing}
                    className="h-11 md:h-8"
                    onClick={() => onAction(appointment, action.key)}
                >
                    {action.label}
                </Button>
            )}
            <QueueRowMenu appointment={appointment} />
        </div>
    );
}

const columnHelper = createDataTableColumnHelper<QueueAppointment>();

/**
 * Kolom antrean (D-265, design/04 §7.3): tidak ada yang dapat diurutkan karena urutan antrean = `sort_order` dari server
 * (ada panel "Atur urutan"). Penempatan sel di grid ponsel: nomor | pasien + waktu | status + aksi.
 */
export const QUEUE_COLUMNS = columnHelper.columns([
    columnHelper.accessor('queue_number', {
        id: 'queue_number',
        header: 'No.',
        cell: ({ row }) => <QueueNumberCell appointment={row.original} />,
        meta: { head: 'w-16', cell: 'col-start-1 row-span-3 row-start-1' },
    }),
    columnHelper.accessor('patient_name', {
        id: 'patient',
        header: 'Pasien',
        cell: ({ row }) => <QueuePatientCell appointment={row.original} />,
        meta: { cell: 'col-span-2 col-start-2 row-start-1 min-w-0 md:w-2/5' },
    }),
    columnHelper.accessor('status_label', {
        id: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={appointmentStatusTone(row.original.status)}>
                {row.original.status_label}
            </Badge>
        ),
        meta: { cell: 'col-start-3 row-start-2 text-right md:text-left' },
    }),
    columnHelper.display({
        id: 'time',
        header: 'Waktu',
        cell: ({ row }) => <QueueTimeCell appointment={row.original} />,
        // Ponsel: dua baris disediakan tetap agar tinggi baris tidak berubah saat status (lebar badge) berganti di polling.
        meta: {
            cell: 'col-start-2 row-start-2 text-sm text-muted-foreground tabular-nums max-md:min-h-10',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <QueueActionsCell appointment={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-span-2 col-start-2 row-start-3 md:w-px',
        },
    }),
]);
