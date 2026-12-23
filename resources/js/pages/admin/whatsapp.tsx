import { Head, Link, router, usePage } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import type { SearchFilter } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import { WhatsappDeliveryTable } from '@/components/admin/whatsapp-delivery-table';
import type { WhatsappDelivery } from '@/components/admin/whatsapp-delivery-table';
import { WhatsappNumberTable } from '@/components/admin/whatsapp-number-table';
import type { WhatsappNumber } from '@/components/admin/whatsapp-number-table';
import {
    WhatsappQrDialog,
    WhatsappServiceAlert,
} from '@/components/admin/whatsapp-qr-dialog';
import type {
    WhatsappPairing,
    WhatsappServiceError,
} from '@/components/admin/whatsapp-qr-dialog';
import { Button } from '@/components/ui/button';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { queue, show } from '@/routes/admin/whatsapp';

type Props = {
    numbers: WhatsappNumber[] | null;
    pairing: WhatsappPairing | null;
    serviceError: WhatsappServiceError | null;
    checkedAt: string;
    deliveries: Paginated<WhatsappDelivery> | null;
    filters: SearchFilter | null;
};

export default function Whatsapp({
    numbers,
    pairing,
    serviceError,
    checkedAt,
    deliveries,
    filters,
}: Props) {
    const { clinicTimezone } = usePage().props;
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

                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p
                            data-test="whatsapp-checked-at"
                            className="text-xs font-medium text-muted-foreground tabular-nums"
                        >
                            Diperiksa pada{' '}
                            {formatDateTimeWithZone(checkedAt, clinicTimezone)}
                        </p>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button asChild variant="outline">
                                <Link
                                    href={queue()}
                                    data-test="whatsapp-queue-link"
                                >
                                    Lihat antrean
                                </Link>
                            </Button>
                            <Button
                                id="whatsapp-reload"
                                type="button"
                                variant="ghost"
                                data-test="whatsapp-reload-button"
                                onClick={() => router.reload()}
                            >
                                <RotateCw aria-hidden />
                                Muat ulang
                            </Button>
                        </div>
                    </div>
                    {numbers !== null ? (
                        <WhatsappNumberTable numbers={numbers} />
                    ) : (
                        serviceError && (
                            <WhatsappServiceAlert error={serviceError} />
                        )
                    )}
                </div>
                {deliveries && filters && (
                    <WhatsappDeliveryTable
                        deliveries={deliveries}
                        q={filters.q}
                    />
                )}
            </div>
            {pairing && (
                <WhatsappQrDialog
                    pairing={pairing}
                    serviceError={serviceError}
                />
            )}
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
