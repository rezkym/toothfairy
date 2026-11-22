import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { SearchFilter } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import { WhatsappDeliveryTable } from '@/components/admin/whatsapp-delivery-table';
import type { WhatsappDelivery } from '@/components/admin/whatsapp-delivery-table';
import { WhatsappPairingResetDialog } from '@/components/admin/whatsapp-pairing-reset-dialog';
import { WhatsappStatusCard } from '@/components/admin/whatsapp-status-card';
import type {
    WhatsappAccount,
    WhatsappConnection,
    WhatsappDeliveryFailures,
    WhatsappServiceError,
    WhatsappSummary,
} from '@/components/admin/whatsapp-status-card';
import { show } from '@/routes/admin/whatsapp';

/**
 * Props kontrak D-202 + D-241 (03-system-design §2.2): lima key lama ditambah `account`, `summary`, `deliveryFailures`; D-255:
 * `deliveries` berpaginasi server dan bisa dicari (`filters.q`).
 */
type Props = {
    connection: WhatsappConnection | null;
    qr: string | null;
    serviceError: WhatsappServiceError | null;
    checkedAt: string;
    deliveries: Paginated<WhatsappDelivery>;
    filters: SearchFilter;
    account: WhatsappAccount | null;
    summary: WhatsappSummary;
    deliveryFailures: WhatsappDeliveryFailures;
};

/**
 * `admin/whatsapp` (design/06 §5, OPS-02, OPS-04, D-202, teks D-203): kartu status koneksi lalu kartu pengiriman terakhir.
 * Tanpa polling; "Muat ulang" = `router.reload`. Tanpa tombol utama: "Pairing ulang" (outline merah) membuka dialog
 * konfirmasi. Fokus setelah dialog ditutup: kembali ke pemicu, atau ke judul kartu status bila pemicu sudah hilang
 * (status berubah menjadi Perlu pairing), agar fokus tidak jatuh ke body (design/04 §8.1).
 */
export default function Whatsapp({
    connection,
    qr,
    serviceError,
    checkedAt,
    deliveries,
    filters,
    account,
    summary,
    deliveryFailures,
}: Props) {
    const { clinicTimezone } = usePage().props;
    const [isResetOpen, setResetOpen] = useState(false);

    return (
        <>
            <Head title="WhatsApp" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        WhatsApp
                    </h1>
                </header>

                <WhatsappStatusCard
                    connection={connection}
                    account={account}
                    summary={summary}
                    deliveryFailures={deliveryFailures}
                    qr={qr}
                    serviceError={serviceError}
                    checkedAt={checkedAt}
                    timeZone={clinicTimezone}
                    onReload={() => router.reload()}
                    onPairingReset={() => setResetOpen(true)}
                />

                <WhatsappDeliveryTable
                    deliveries={deliveries}
                    q={filters.q}
                    timeZone={clinicTimezone}
                />
            </div>

            <WhatsappPairingResetDialog
                open={isResetOpen}
                onOpenChange={setResetOpen}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    (
                        document.querySelector<HTMLElement>(
                            '[data-test="pairing-reset-button"]',
                        ) ?? document.getElementById('whatsapp-status-title')
                    )?.focus();
                }}
            />
        </>
    );
}

Whatsapp.layout = {
    breadcrumbs: [
        {
            title: 'WhatsApp',
            href: show(),
        },
    ],
};
