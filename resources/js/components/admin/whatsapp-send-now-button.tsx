import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { sendNow } from '@/routes/admin/whatsapp/queue';

export function SendNowButton({
    requestId,
    patientName,
}: {
    requestId: string;
    patientName: string;
}) {
    const [processing, setProcessing] = useState(false);
    const button = useRef<HTMLButtonElement>(null);
    const restoreFocus = useRef(false);

    useEffect(() => {
        if (!processing && restoreFocus.current) {
            restoreFocus.current = false;
            if (document.activeElement === document.body) {
                button.current?.focus({ preventScroll: true });
            }
        }
    }, [processing]);

    function submit() {
        const trigger = button.current;
        restoreFocus.current = trigger === document.activeElement;
        setProcessing(true);
        router.post(
            sendNow.url(requestId),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    if (
                        restoreFocus.current &&
                        !trigger?.isConnected &&
                        document.activeElement === document.body
                    ) {
                        document
                            .getElementById('whatsapp-queue-reload')
                            ?.focus({ preventScroll: true });
                    }
                    setProcessing(false);
                },
            },
        );
    }

    return (
        <Button
            ref={button}
            type="button"
            variant="outline"
            size="sm"
            className="h-11 md:h-8"
            aria-label={`Kirim sekarang pesan ${patientName}`}
            disabled={processing}
            onClick={submit}
        >
            {processing && <Spinner />}
            Kirim sekarang
        </Button>
    );
}
