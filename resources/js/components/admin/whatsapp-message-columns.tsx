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
    // Hanya daftar gagal yang mengirimnya (domains/12-whatsapp-service/ui.md §2); tabel menunggu tidak.
    not_sent_reason?: string | null;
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

function recipientCell({ patient_name, phone_masked }: WhatsappMessageRow) {
    if (patient_name === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <>
            <p>{patient_name}</p>
            <p className="text-sm font-normal tabular-nums md:text-xs md:text-muted-foreground">
                <WhatsappMessageValue label="Nomor:" value={phone_masked} />
            </p>
        </>
    );
}

// Percobaan berikutnya untuk pesan yang masih antre, percobaan berjalan atau terakhir untuk lainnya.
function attemptNumber({ state, attempt }: WhatsappMessageRow): number {
    return state === 'queued' ? attempt + 1 : attempt;
}

// Pesan yang ditutup karena jawaban "tidak boleh" bukan kegagalan kirim: badge netral dan alasan menggantikan percobaan (D-969, D-972).
// Di ponsel alasan tampil sebagai baris rincian di sel "Gagal pada" agar nama dan nomor tetap satu baris (D-973).
function StateCell({ row }: { row: WhatsappMessageRow }) {
    if (row.not_sent_reason) {
        return (
            <>
                <Badge tone="neutral">{row.state_label}</Badge>
                <p className="text-xs text-muted-foreground max-md:hidden">
                    {row.not_sent_reason}
                </p>
            </>
        );
    }

    return (
        <>
            <Badge tone={toneByState[row.state]}>{row.state_label}</Badge>
            <p className="text-xs text-muted-foreground tabular-nums">
                <span className="md:hidden">Percobaan: </span>
                <span className="max-md:hidden">percobaan </span>
                <span className="whitespace-nowrap">{`ke-${attemptNumber(row)}`}</span>
            </p>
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
            id: 'recipient',
            header: 'Penerima',
            cell: ({ row }) => recipientCell(row.original),
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-start-1 row-start-1 min-w-0 break-words text-base font-semibold md:text-sm md:font-medium`,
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
                cell: `${COLUMN_PADDING} col-span-full row-start-3`,
            },
        }),
        column.accessor((row) => row.state, {
            id: 'state',
            header: 'Status',
            cell: ({ row }) => <StateCell row={row.original} />,
            meta: {
                head: COLUMN_PADDING,
                cell: `${COLUMN_PADDING} col-start-2 row-start-1 text-right md:text-left`,
            },
        }),
    ];
}
