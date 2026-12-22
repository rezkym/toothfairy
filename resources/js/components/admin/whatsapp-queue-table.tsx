import { createContext, useContext } from 'react';
import type { ReactNode } from 'react';
import {
    COLUMN_PADDING,
    WhatsappMessageValue,
    whatsappMessageColumns,
} from '@/components/admin/whatsapp-message-columns';
import type { WhatsappMessageRow } from '@/components/admin/whatsapp-message-columns';
import {
    formatWhatsappSchedule,
    useWhatsappQueueClock,
} from '@/components/admin/whatsapp-countdown';
import type { WhatsappSchedule } from '@/components/admin/whatsapp-countdown';
import { SendNowButton } from '@/components/admin/whatsapp-send-now-button';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { queue } from '@/routes/admin/whatsapp';

export type WhatsappWaitingMessage = WhatsappMessageRow &
    WhatsappSchedule & {
        kind: 'otp' | 'notification';
        can_send_now: boolean;
    };

const QueueClock = createContext(0);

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

// Jam ada di komponen sendiri agar detak per detik tidak membangun ulang data tabel.
function WhatsappQueueClock({
    checkedAt,
    children,
}: {
    checkedAt: string;
    children: ReactNode;
}) {
    return (
        <QueueClock.Provider value={useWhatsappQueueClock(checkedAt)}>
            {children}
        </QueueClock.Provider>
    );
}

export function WhatsappQueueTable({
    waiting,
    checkedAt,
}: {
    waiting: WhatsappWaitingMessage[];
    checkedAt: string;
}) {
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
        <WhatsappQueueClock checkedAt={checkedAt}>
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
        </WhatsappQueueClock>
    );
}
