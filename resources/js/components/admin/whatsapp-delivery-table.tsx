import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format-date';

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

// Tone per WhatsappDeliveryState = design/04 §5.2 (satu sumber).
const toneByState: Record<WhatsappDelivery['delivery_state'], BadgeTone> = {
    queued: 'neutral',
    attempted: 'info',
    accepted_by_client: 'success',
    failed: 'danger',
    connection_disconnected: 'danger',
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';

/**
 * Kartu "Pengiriman terakhir" `admin/whatsapp` (design/06 §5, D-202, teks D-203): tabel waktu, nomor tersamar, percobaan,
 * badge `WhatsappDeliveryState` (label server D-20), kode galat ("—" bila kosong). Di ponsel menjadi daftar (design/03 §6):
 * baris 1 nomor + status, baris 2 waktu + percobaan, baris 3 kode galat. Kosong = judul tetap + satu kalimat (design/04 §10).
 */
export function WhatsappDeliveryTable({
    deliveries,
    timeZone,
}: {
    deliveries: WhatsappDelivery[];
    timeZone: string;
}) {
    return (
        <section
            data-test="whatsapp-deliveries"
            aria-labelledby="whatsapp-deliveries-title"
        >
            <Card className="gap-4 rounded-2xl p-4 shadow-none md:p-5">
                <div className="space-y-1">
                    <h2
                        id="whatsapp-deliveries-title"
                        className="text-base font-semibold"
                    >
                        Pengiriman terakhir
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        10 pengiriman kode OTP terbaru.
                    </p>
                </div>

                {deliveries.length === 0 ? (
                    <p
                        data-test="whatsapp-deliveries-empty"
                        className="text-muted-foreground"
                    >
                        Belum ada pengiriman kode OTP.
                    </p>
                ) : (
                    <table
                        data-test="whatsapp-delivery-table"
                        className="block w-full text-sm md:table"
                    >
                        <thead className="sr-only md:not-sr-only md:table-header-group">
                            <tr className="md:table-row">
                                <th className={HEAD}>Waktu</th>
                                <th className={HEAD}>Nomor tujuan</th>
                                <th className={`${HEAD} text-right`}>
                                    Percobaan
                                </th>
                                <th className={HEAD}>Status</th>
                                <th className={HEAD}>Kode galat</th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {deliveries.map((delivery) => (
                                <DeliveryRow
                                    key={delivery.id}
                                    delivery={delivery}
                                    timeZone={timeZone}
                                />
                            ))}
                        </tbody>
                    </table>
                )}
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
        <tr
            data-test={id}
            className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 last:border-b-0 hover:bg-accent md:table-row md:py-0"
        >
            <td
                data-test={`${id}-time`}
                className={`col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums ${CELL}`}
            >
                {formatDateTime(delivery.attempted_at, timeZone)}
            </td>
            <td
                className={`col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium ${CELL}`}
            >
                <span data-test={`${id}-phone`}>{delivery.phone_masked}</span>
            </td>
            <td
                data-test={`${id}-attempt`}
                className={`col-start-2 row-start-2 text-right text-sm text-muted-foreground tabular-nums ${CELL}`}
            >
                <span className="md:hidden">Percobaan </span>ke-
                {delivery.attempt_number}
            </td>
            <td
                className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
            >
                <Badge
                    data-test={`${id}-state`}
                    tone={toneByState[delivery.delivery_state]}
                >
                    {delivery.delivery_state_label}
                </Badge>
            </td>
            <td
                data-test={`${id}-error`}
                className={`col-span-2 col-start-1 row-start-3 text-sm break-all text-muted-foreground ${CELL}`}
            >
                <span className="md:hidden">Kode galat: </span>
                {delivery.error_code ?? '—'}
            </td>
        </tr>
    );
}
