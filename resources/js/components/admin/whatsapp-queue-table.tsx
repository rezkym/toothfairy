import { router } from '@inertiajs/react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import {
    formatWhatsappSchedule,
    useWhatsappQueueClock,
} from '@/components/admin/whatsapp-countdown';
import type { WhatsappSchedule } from '@/components/admin/whatsapp-countdown';
import { toneByState } from '@/components/admin/whatsapp-delivery-table';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { queue } from '@/routes/admin/whatsapp';
import { sendNow } from '@/routes/admin/whatsapp/queue';

export type WhatsappMessageRow = {
    request_id: string | null;
    kind_label: string;
    patient_name: string | null;
    phone_masked: string | null;
    branch_name: string | null;
    state: keyof typeof toneByState;
    state_label: string;
    attempt: number;
};

export type WhatsappWaitingMessage = WhatsappMessageRow &
    WhatsappSchedule & {
        kind: 'otp' | 'notification';
        can_send_now: boolean;
    };

const QueueClock = createContext(0);

// Sidebar tampil sebelum lebar isi bertambah, seperti tabel nomor WhatsApp.
const COLUMN_PADDING = 'lg:px-2 xl:px-3';

export function WhatsappMessageValue({
    label,
    value,
}: {
    label: string;
    value: string | null;
}) {
    return (
        <>
            <span className="text-muted-foreground md:hidden">{label} </span>
            <span
                className={value === null ? 'text-muted-foreground' : undefined}
            >
                {value ?? '—'}
            </span>
        </>
    );
}

export function whatsappMessageColumns<Row extends WhatsappMessageRow>() {
    const column = createDataTableColumnHelper<Row>();

    return [
        column.accessor((row) => row.kind_label, {
            id: 'kind',
            header: 'Jenis',
            cell: ({ row }) => (
                <WhatsappMessageValue
                    label="Jenis:"
                    value={row.original.kind_label}
                />
            ),
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-span-full row-start-2`,
            },
        }),
        column.accessor((row) => row.patient_name, {
            id: 'patient',
            header: 'Nama pasien',
            cell: ({ row }) => (
                <span
                    className={
                        row.original.patient_name === null
                            ? 'text-muted-foreground'
                            : undefined
                    }
                >
                    {row.original.patient_name ?? '—'}
                </span>
            ),
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-start-1 row-start-1 min-w-0 break-words text-base font-semibold md:text-sm md:font-medium`,
            },
        }),
        column.accessor((row) => row.phone_masked, {
            id: 'phone',
            header: 'Nomor tujuan',
            cell: ({ row }) => (
                <WhatsappMessageValue
                    label="Nomor tujuan:"
                    value={row.original.phone_masked}
                />
            ),
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-span-full row-start-3 tabular-nums`,
            },
        }),
        column.accessor((row) => row.branch_name, {
            id: 'branch',
            header: 'Cabang',
            cell: ({ row }) => (
                <WhatsappMessageValue
                    label="Cabang:"
                    value={row.original.branch_name}
                />
            ),
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-span-full row-start-4`,
            },
        }),
        column.accessor((row) => row.state, {
            id: 'state',
            header: 'Status',
            cell: ({ row }) => (
                <Badge tone={toneByState[row.original.state]}>
                    {row.original.state_label}
                </Badge>
            ),
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-start-2 row-start-1 text-right md:text-left`,
            },
        }),
    ];
}

function ScheduleCell({ row }: { row: WhatsappWaitingMessage }) {
    const now = useContext(QueueClock);
    return (
        <WhatsappMessageValue
            label="Jadwal kirim:"
            value={
                row.state === 'attempted'
                    ? null
                    : formatWhatsappSchedule(row, now)
            }
        />
    );
}

function SendNowButton({
    requestId,
    patientName,
}: {
    requestId: string;
    patientName: string;
}) {
    const [processing, setProcessing] = useState(false);
    const button = useRef<HTMLButtonElement>(null);
    const restoreFocus = useRef(false);

    useEffect(() => {
        if (!processing && restoreFocus.current) {
            restoreFocus.current = false;
            if (document.activeElement === document.body) {
                button.current?.focus({ preventScroll: true });
            }
        }
    }, [processing]);

    function submit() {
        const trigger = button.current;
        restoreFocus.current = trigger === document.activeElement;
        setProcessing(true);
        router.post(
            sendNow.url(requestId),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    if (
                        restoreFocus.current &&
                        !trigger?.isConnected &&
                        document.activeElement === document.body
                    ) {
                        document
                            .getElementById('whatsapp-queue-reload')
                            ?.focus({ preventScroll: true });
                    }
                    setProcessing(false);
                },
            },
        );
    }

    return (
        <Button
            ref={button}
            type="button"
            variant="outline"
            size="sm"
            className="h-11 md:h-8"
            aria-label={`Kirim sekarang pesan ${patientName}`}
            disabled={processing}
            onClick={submit}
        >
            {processing && <Spinner />}
            Kirim sekarang
        </Button>
    );
}

type WaitingRow = WhatsappWaitingMessage & { rowKey: string };
const column = createDataTableColumnHelper<WaitingRow>();
const columns = column.columns([
    ...whatsappMessageColumns<WaitingRow>(),
    column.accessor('scheduled_at', {
        header: 'Jadwal kirim',
        cell: ({ row }) => <ScheduleCell row={row.original} />,
        meta: {
            head: COLUMN_PADDING,
            cell: `${COLUMN_PADDING} col-span-full row-start-5 tabular-nums`,
        },
    }),
    column.accessor('attempt', {
        header: 'Percobaan',
        cell: ({ row }) => {
            const { attempt, state } = row.original;
            const number = state === 'queued' ? attempt + 1 : attempt;
            return (
                <WhatsappMessageValue
                    label="Percobaan:"
                    value={`ke-${number}`}
                />
            );
        },
        meta: {
            head: `${COLUMN_PADDING} text-right`,
            cell: `${COLUMN_PADDING} col-span-full row-start-6 tabular-nums md:text-right`,
        },
    }),
    column.display({
        id: 'action',
        header: 'Aksi',
        cell: ({ row }) => {
            const { can_send_now, request_id, patient_name } = row.original;
            return can_send_now &&
                request_id !== null &&
                patient_name !== null ? (
                <SendNowButton
                    requestId={request_id}
                    patientName={patient_name}
                />
            ) : null;
        },
        meta: {
            hideHeader: true,
            cell: 'col-span-full row-start-7 text-right',
        },
    }),
]);

export function WhatsappQueueTable({
    waiting,
    checkedAt,
}: {
    waiting: WhatsappWaitingMessage[];
    checkedAt: string;
}) {
    const now = useWhatsappQueueClock(checkedAt);
    const table = useDataTable({
        columns,
        rows: waiting.map((message, index) => ({
            ...message,
            rowKey: message.request_id ?? `anonymous-${index}`,
        })),
        getRowId: (row) => row.rowKey,
        url: queue.url(),
        selectable: false,
    });

    return (
        <QueueClock.Provider value={now}>
            <DataTable
                table={table}
                data-test="whatsapp-queue-table"
                showSortSelect={false}
                emptyState={
                    <p data-test="whatsapp-queue-empty">
                        Belum ada pesan yang menunggu dikirim.
                    </p>
                }
            />
        </QueueClock.Provider>
    );
}
