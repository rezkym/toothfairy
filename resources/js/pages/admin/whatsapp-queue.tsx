import { Head, router, usePage } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import { WhatsappFailedTable } from '@/components/admin/whatsapp-failed-table';
import type { WhatsappFailedMessage } from '@/components/admin/whatsapp-failed-table';
import { WhatsappServiceAlert } from '@/components/admin/whatsapp-qr-dialog';
import type { WhatsappServiceError } from '@/components/admin/whatsapp-qr-dialog';
import { WhatsappQueueTable } from '@/components/admin/whatsapp-queue-table';
import type { WhatsappWaitingMessage } from '@/components/admin/whatsapp-queue-table';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { queue, show } from '@/routes/admin/whatsapp';

const title = 'Antrean pesan WhatsApp';

type Props = {
    waiting: WhatsappWaitingMessage[] | null;
    failed: Paginated<WhatsappFailedMessage>;
    serviceError: WhatsappServiceError | null;
    checkedAt: string;
};

export default function WhatsappQueue({
    waiting,
    failed,
    serviceError,
    checkedAt,
}: Props) {
    const { clinicTimezone } = usePage().props;

    return (
        <>
            <Head title={title} />
            <div className="space-y-6">
                <header>
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        {title}
                    </h1>
                </header>
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs font-medium text-muted-foreground tabular-nums">
                            Diperiksa pada{' '}
                            {formatDateTimeWithZone(checkedAt, clinicTimezone)}
                        </p>
                        <Button
                            id="whatsapp-queue-reload"
                            type="button"
                            variant="ghost"
                            data-test="whatsapp-queue-reload"
                            onClick={() => router.reload()}
                        >
                            <RotateCw aria-hidden />
                            Muat ulang
                        </Button>
                    </div>
                    <section aria-labelledby="whatsapp-queue-waiting-title">
                        <Card>
                            <h2
                                id="whatsapp-queue-waiting-title"
                                className="text-base font-semibold"
                            >
                                Menunggu dikirim
                            </h2>
                            {waiting !== null ? (
                                <WhatsappQueueTable
                                    waiting={waiting}
                                    checkedAt={checkedAt}
                                />
                            ) : (
                                serviceError && (
                                    <WhatsappServiceAlert
                                        error={serviceError}
                                    />
                                )
                            )}
                        </Card>
                    </section>
                </div>
                <section aria-labelledby="whatsapp-queue-failed-title">
                    <Card>
                        <h2
                            id="whatsapp-queue-failed-title"
                            className="text-base font-semibold"
                        >
                            Gagal terkirim
                        </h2>
                        <WhatsappFailedTable
                            failed={failed}
                            clinicTimezone={clinicTimezone}
                        />
                    </Card>
                </section>
            </div>
        </>
    );
}

WhatsappQueue.layout = {
    breadcrumbs: [
        { title: 'WhatsApp', href: show() },
        { title, href: queue() },
    ],
};
