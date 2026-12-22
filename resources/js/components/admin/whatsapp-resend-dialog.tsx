import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { resend } from '@/routes/admin/whatsapp/queue';

export function WhatsappResendDialog({
    requestId,
    patientName,
    trigger,
    onClose,
}: {
    requestId: string;
    patientName: string;
    trigger: HTMLElement | null;
    onClose: () => void;
}) {
    const back = useRef<HTMLButtonElement>(null);
    const [processing, setProcessing] = useState(false);

    function confirm() {
        setProcessing(true);
        router.post(
            resend.url(requestId),
            {},
            {
                preserveScroll: true,
                onSuccess: onClose,
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
        >
            <DialogContent
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    back.current?.focus();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    if (
                        !document.querySelector(
                            '[role="dialog"][data-state="open"]',
                        )
                    ) {
                        (trigger?.isConnected
                            ? trigger
                            : document.getElementById('whatsapp-queue-reload')
                        )?.focus({ preventScroll: true });
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle className="pr-6 break-words">
                        Kirim ulang pesan ke {patientName}?
                    </DialogTitle>
                    <DialogDescription>
                        Pesan disusun ulang dari data pendaftaran sekarang dan
                        dikirim ke nomor penerima yang tersimpan saat ini.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        ref={back}
                        type="button"
                        variant="outline"
                        onClick={onClose}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="button"
                        disabled={processing}
                        onClick={confirm}
                    >
                        {processing && <Spinner />}
                        Kirim ulang
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
