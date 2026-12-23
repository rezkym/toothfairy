import { createContext, useContext, useState } from 'react';
import {
    COLUMN_PADDING,
    WhatsappMessageValue,
    whatsappMessageColumns,
} from '@/components/admin/whatsapp-message-columns';
import type { WhatsappMessageRow } from '@/components/admin/whatsapp-message-columns';
import { WhatsappResendDialog } from '@/components/admin/whatsapp-resend-dialog';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { queue } from '@/routes/admin/whatsapp';

export type WhatsappFailedMessage = WhatsappMessageRow & {
    request_id: string;
    patient_name: string;
    phone_masked: string;
    branch_name: string;
    state: 'failed' | 'connection_disconnected';
    failed_at: string;
    can_resend: boolean;
    not_sent_reason: string | null;
    resend_blocked_reason: string | null;
};

const ClinicTimezone = createContext('');

function FailedTime({ row }: { row: WhatsappFailedMessage }) {
    const clinicTimezone = useContext(ClinicTimezone);
    return (
        <>
            <WhatsappMessageValue
                label="Gagal pada:"
                value={formatDateTimeWithZone(row.failed_at, clinicTimezone)}
            />
            {row.not_sent_reason && (
                <p className="md:hidden">
                    <WhatsappMessageValue
                        label="Alasan:"
                        value={row.not_sent_reason}
                    />
                </p>
            )}
        </>
    );
}

function ResendCell({ row }: { row: WhatsappFailedMessage }) {
    const [trigger, setTrigger] = useState<HTMLButtonElement | null>(null);

    return (
        <>
            {row.can_resend ? (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="h-11 md:h-8"
                    data-test={`whatsapp-resend-${row.request_id}`}
                    aria-label={`Kirim ulang pesan ${row.patient_name}`}
                    onClick={(event) => setTrigger(event.currentTarget)}
                >
                    Kirim ulang
                </Button>
            ) : (
                <span className="text-muted-foreground">
                    {row.resend_blocked_reason ?? '—'}
                </span>
            )}
            {trigger && (
                <WhatsappResendDialog
                    requestId={row.request_id}
                    patientName={row.patient_name}
                    trigger={trigger}
                    onClose={() => setTrigger(null)}
                />
            )}
        </>
    );
}

const column = createDataTableColumnHelper<WhatsappFailedMessage>();
const columns = column.columns([
    ...whatsappMessageColumns<WhatsappFailedMessage>(),
    column.accessor('failed_at', {
        header: 'Gagal pada',
        cell: ({ row }) => <FailedTime row={row.original} />,
        meta: {
            head: COLUMN_PADDING,
            cell: `${COLUMN_PADDING} col-span-full row-start-4 tabular-nums`,
        },
    }),
    column.display({
        id: 'action',
        header: 'Aksi',
        cell: ({ row }) => <ResendCell row={row.original} />,
        meta: {
            hideHeader: true,
            head: COLUMN_PADDING,
            cell: `${COLUMN_PADDING} col-span-full row-start-5 text-right`,
        },
    }),
]);

export function WhatsappFailedTable({
    failed,
    clinicTimezone,
}: {
    failed: Paginated<WhatsappFailedMessage>;
    clinicTimezone: string;
}) {
    const table = useDataTable({
        columns,
        rows: failed.data,
        paginator: failed,
        getRowId: (row) => row.request_id,
        url: queue.url(),
        selectable: false,
    });

    return (
        <ClinicTimezone.Provider value={clinicTimezone}>
            <DataTable
                table={table}
                data-test="whatsapp-failed-table"
                showSortSelect={false}
                emptyState={
                    <p data-test="whatsapp-failed-empty">
                        Belum ada pesan yang gagal terkirim.
                    </p>
                }
                pagination={{ label: 'Halaman daftar pesan gagal' }}
            />
        </ClinicTimezone.Provider>
    );
}
