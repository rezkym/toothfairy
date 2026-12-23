import { usePage } from '@inertiajs/react';
import { AdminListSection } from '@/components/admin/admin-list-section';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import type { Paginated } from '@/components/paginated';
import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format-date';
import { show } from '@/routes/admin/whatsapp';

/** Bentuk WhatsappDeliveryAttemptResource (domains/12-whatsapp-service/backend.md §5, D-202). */
export type WhatsappDelivery = {
    id: number;
    attempted_at: string;
    phone_masked: string;
    attempt_number: number;
    delivery_state:
        | 'queued'
        | 'attempted'
        | 'accepted_by_client'
        | 'failed'
        | 'connection_disconnected';
    delivery_state_label: string;
    error_code: string | null;
};

// Tone per WhatsappDeliveryState = design/04-components/02-cards-alerts-badges.md §8.2 (satu sumber).
export const toneByState: Record<
    WhatsappDelivery['delivery_state'],
    BadgeTone
> = {
    queued: 'neutral',
    attempted: 'info',
    accepted_by_client: 'success',
    failed: 'danger',
    connection_disconnected: 'danger',
};

const columnHelper = createDataTableColumnHelper<WhatsappDelivery>();

function AttemptedAtCell({ delivery }: { delivery: WhatsappDelivery }) {
    const { clinicTimezone } = usePage().props;

    return formatDateTime(delivery.attempted_at, clinicTimezone);
}

/**
 * Kolom daftar pengiriman OTP (domains/11-admin-settings/ui.md §2, D-202, D-203; D-265): waktu (zona klinik), nomor tersamar, percobaan ke-n, badge
 * `WhatsappDeliveryState` (label server D-20), kode galat ("—" bila kosong). Ponsel: baris 1 nomor + status, baris 2 waktu +
 * percobaan, baris 3 kode galat. Tanpa urut kolom.
 */
const deliveryColumns = columnHelper.columns([
    columnHelper.accessor('attempted_at', {
        id: 'attempted_at',
        header: 'Waktu',
        cell: ({ row }) => <AttemptedAtCell delivery={row.original} />,
        meta: {
            testId: 'time',
            cell: 'col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.accessor('phone_masked', {
        id: 'phone',
        header: 'Nomor tujuan',
        meta: {
            testId: 'phone',
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium',
        },
    }),
    columnHelper.accessor('attempt_number', {
        id: 'attempt',
        header: 'Percobaan',
        cell: ({ row }) => (
            <>
                <span className="md:hidden">Percobaan </span>ke-
                {row.original.attempt_number}
            </>
        ),
        meta: {
            head: 'text-right',
            testId: 'attempt',
            cell: 'col-start-2 row-start-2 text-right text-sm text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.accessor('delivery_state', {
        id: 'state',
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={toneByState[row.original.delivery_state]}>
                {row.original.delivery_state_label}
            </Badge>
        ),
        meta: {
            testId: 'state',
            cell: 'col-start-2 row-start-1 text-right md:text-left',
        },
    }),
    columnHelper.accessor('error_code', {
        id: 'error',
        header: 'Kode galat',
        cell: ({ row }) => (
            <>
                <span className="md:hidden">Kode galat: </span>
                {row.original.error_code ?? '—'}
            </>
        ),
        meta: {
            testId: 'error',
            cell: 'col-span-2 col-start-1 row-start-3 text-sm break-all text-muted-foreground',
        },
    }),
]);

/**
 * Kartu "Pengiriman terakhir" `admin/whatsapp` (domains/11-admin-settings/ui.md §2, D-202, teks D-203, D-255, D-265): pengiriman OTP terbaru dulu,
 * berpaginasi server dan bisa dicari (kode galat dan label status; nomor tujuan tersamar tidak dicari) lewat
 * `AdminListSection`. Kosong: kartu dan tabel tetap tampil, kalimat kosong berada di satu baris yang menjangkau semua kolom
 * (D-273).
 */
export function WhatsappDeliveryTable({
    deliveries,
    q,
}: {
    deliveries: Paginated<WhatsappDelivery>;
    q: string | null;
}) {
    return (
        <section
            data-test="whatsapp-deliveries"
            aria-labelledby="whatsapp-deliveries-title"
        >
            <Card>
                <div className="space-y-1">
                    <h2
                        id="whatsapp-deliveries-title"
                        className="text-base font-semibold"
                    >
                        Pengiriman terakhir
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Pengiriman kode OTP, terbaru lebih dulu.
                    </p>
                </div>

                <AdminListSection
                    id="whatsapp-deliveries"
                    data-test="whatsapp-delivery-table"
                    noun="pengiriman"
                    search={{
                        label: 'Cari pengiriman',
                        placeholder: 'Status atau kode galat',
                    }}
                    url={show.url()}
                    q={q}
                    list={deliveries}
                    columns={deliveryColumns}
                    getRowId={(delivery) => String(delivery.id)}
                    emptyText="Belum ada pengiriman kode OTP."
                    paginationLabel="Halaman daftar pengiriman OTP"
                    rowProps={(delivery) => ({
                        'data-test': `delivery-${delivery.id}`,
                    })}
                />
            </Card>
        </section>
    );
}
