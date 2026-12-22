import { router } from '@inertiajs/react';
import { useRef, useState, type RefObject } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { whatsapp } from '@/routes/staff/queue/delay';

/** Bentuk flash `delayWhatsapp` (domains/05-queue/backend.md §5) dalam camelCase; disalin halaman saat jadwal mundur tersimpan. */
export type SessionDelayWhatsappTarget = {
    sessionId: number;
    historyIds: number[];
    recipientCount: number;
};

const TEXT = {
    title: (count: number) =>
        `Kirim pemberitahuan ke ${count} pasien yang belum dilayani?`,
    effect: 'Pasien menerima perkiraan menit mundur lewat WhatsApp, tanpa alasan.',
    skip: 'Jangan kirim',
    send: 'Kirim',
    failed: 'Gagal mengirim pemberitahuan. Periksa koneksi lalu coba lagi.',
};

/** Isi pop-up; galat bisnis (kunci `status`) dan galat jaringan tampil sebagai alert danger di dalamnya, pop-up tetap terbuka. Radix membuang isi saat tertutup. */
function Body({
    target,
    onOpenChange,
    titleRef,
}: {
    target: SessionDelayWhatsappTarget;
    onOpenChange: (open: boolean) => void;
    titleRef: RefObject<HTMLHeadingElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function failed(): false {
        setError(TEXT.failed);
        return false;
    }

    function send() {
        router.post(
            whatsapp.url(target.sessionId),
            { history_ids: target.historyIds },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                },
                onSuccess: () => onOpenChange(false),
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? TEXT.failed),
                onNetworkError: failed,
                onHttpException: failed,
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle
                    ref={titleRef}
                    tabIndex={-1}
                    data-test="session-delay-whatsapp-title"
                >
                    {TEXT.title(target.recipientCount)}
                </DialogTitle>
                <DialogDescription>{TEXT.effect}</DialogDescription>
            </DialogHeader>
            {error !== null && (
                <Alert
                    variant="danger"
                    data-test="session-delay-whatsapp-error"
                >
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-test="session-delay-whatsapp-skip"
                    onClick={() => onOpenChange(false)}
                >
                    {TEXT.skip}
                </Button>
                <Button
                    type="button"
                    disabled={processing}
                    data-test="session-delay-whatsapp-send"
                    onClick={send}
                >
                    {processing && <Spinner />}
                    {TEXT.send}
                </Button>
            </DialogFooter>
        </>
    );
}

/** Pop-up "Kirim pemberitahuan" sesudah jadwal mundur disimpan (09-notifications/ui.md §3.3, D-938): jumlah N dan pilihan kirim saja; fokus awal di judul, klik luar tidak menutup. */
export function SessionDelayWhatsappDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: SessionDelayWhatsappTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const titleRef = useRef<HTMLHeadingElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="session-delay-whatsapp-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    titleRef.current?.focus();
                }}
                onPointerDownOutside={(event) => event.preventDefault()}
                onInteractOutside={(event) => event.preventDefault()}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <Body
                        target={target}
                        onOpenChange={onOpenChange}
                        titleRef={titleRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
