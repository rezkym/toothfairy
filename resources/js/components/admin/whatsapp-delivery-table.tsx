import { AdminListSection } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/format-date';
import { show } from '@/routes/admin/whatsapp';

/** Bentuk WhatsappDeliveryAttemptResource (03-system-design §2.2, D-202). */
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

const COLUMN_COUNT = 5;

// Tone per WhatsappDeliveryState = design/04 §5.2 (satu sumber).
const toneByState: Record<WhatsappDelivery['delivery_state'], BadgeTone> = {
    queued: 'neutral',
    attempted: 'info',
    accepted_by_client: 'success',
    failed: 'danger',
    connection_disconnected: 'danger',
};

/**
 * Kartu "Pengiriman terakhir" `admin/whatsapp` (design/06 §5, D-202, teks D-203, D-255): pengiriman OTP terbaru dulu,
 * berpaginasi server dan bisa dicari (kode galat dan label status; nomor tujuan tersamar tidak dicari): waktu, nomor tersamar,
 * percobaan, badge `WhatsappDeliveryState` (label server D-20), kode galat ("—" bila kosong). Di ponsel menjadi daftar
 * (design/03 §6): baris 1 nomor + status, baris 2 waktu + percobaan, baris 3 kode galat. Kosong: kartu dan tabel tetap
 * tampil, kalimat kosong berada di satu baris yang menjangkau semua kolom (D-273).
 */
export function WhatsappDeliveryTable({
    deliveries,
    q,
    timeZone,
}: {
    deliveries: Paginated<WhatsappDelivery>;
    q: string | null;
    timeZone: string;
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
                    noun="pengiriman"
                    search={{
                        label: 'Cari pengiriman',
                        placeholder: 'Status atau kode galat',
                    }}
                    url={show.url()}
                    q={q}
                    meta={deliveries.meta}
                    links={deliveries.links}
                    emptyText="Belum ada pengiriman kode OTP."
                    paginationLabel="Halaman daftar pengiriman OTP"
                >
                    {(emptyState) => (
                        <Table data-test="whatsapp-delivery-table">
                            <TableHeader>
                                <TableRow variant="head">
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Nomor tujuan</TableHead>
                                    <TableHead className="text-right">
                                        Percobaan
                                    </TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Kode galat</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {deliveries.data.length === 0 && (
                                    <TableEmpty columnCount={COLUMN_COUNT}>
                                        {emptyState}
                                    </TableEmpty>
                                )}
                                {deliveries.data.map((delivery) => (
                                    <DeliveryRow
                                        key={delivery.id}
                                        delivery={delivery}
                                        timeZone={timeZone}
                                    />
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </AdminListSection>
            </Card>
        </section>
    );
}

function DeliveryRow({
    delivery,
    timeZone,
}: {
    delivery: WhatsappDelivery;
    timeZone: string;
}) {
    const id = `delivery-${delivery.id}`;

    return (
        <TableRow data-test={id}>
            <TableCell
                data-test={`${id}-time`}
                className="col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums"
            >
                {formatDateTime(delivery.attempted_at, timeZone)}
            </TableCell>
            <TableCell className="col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium">
                <span data-test={`${id}-phone`}>{delivery.phone_masked}</span>
            </TableCell>
            <TableCell
                data-test={`${id}-attempt`}
                className="col-start-2 row-start-2 text-right text-sm text-muted-foreground tabular-nums"
            >
                <span className="md:hidden">Percobaan </span>ke-
                {delivery.attempt_number}
            </TableCell>
            <TableCell className="col-start-2 row-start-1 text-right md:text-left">
                <Badge
                    data-test={`${id}-state`}
                    tone={toneByState[delivery.delivery_state]}
                >
                    {delivery.delivery_state_label}
                </Badge>
            </TableCell>
            <TableCell
                data-test={`${id}-error`}
                className="col-span-2 col-start-1 row-start-3 text-sm break-all text-muted-foreground"
            >
                <span className="md:hidden">Kode galat: </span>
                {delivery.error_code ?? '—'}
            </TableCell>
        </TableRow>
    );
}
