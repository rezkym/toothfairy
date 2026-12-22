import { toneByState } from '@/components/admin/whatsapp-delivery-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { Badge } from '@/components/ui/badge';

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

// Sidebar tampil sebelum lebar isi bertambah, seperti tabel nomor WhatsApp.
export const COLUMN_PADDING = 'lg:px-2 xl:px-3';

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
