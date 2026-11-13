import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { CONTROL_SIZE } from '@/components/form-sheet';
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
import { pairingReset } from '@/routes/admin/whatsapp';

/**
 * Dialog "Paksa pairing ulang?" (design/04 §8.1, teks D-202): "Kembali" (outline, fokus awal karena aksi merusak) +
 * "Paksa pairing ulang" (destructive) → POST `admin.whatsapp.pairing-reset` (body kosong). Server selalu redirect ke
 * halaman status dengan toast hasil (sukses/peringatan/galat), jadi dialog ditutup saat permintaan selesai.
 * Fokus kembali diurus `onCloseAutoFocus` milik halaman.
 */
export function WhatsappPairingResetDialog({
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);
    const [processing, setProcessing] = useState(false);

    function confirm() {
        router.post(
            pairingReset.url(),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    onOpenChange(false);
                },
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="pairing-reset-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <DialogHeader>
                    <DialogTitle>Paksa pairing ulang?</DialogTitle>
                    <DialogDescription>
                        Tautan WhatsApp klinik saat ini akan diputus dan kode
                        OTP tidak bisa dikirim sampai kode QR baru dipindai.
                        Pasien yang lupa password akan diarahkan menghubungi
                        asisten klinik.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter>
                    <Button
                        ref={cancelRef}
                        type="button"
                        variant="outline"
                        data-test="cancel-pairing-reset-button"
                        className={CONTROL_SIZE}
                        onClick={() => onOpenChange(false)}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={processing}
                        data-test="confirm-pairing-reset-button"
                        className={CONTROL_SIZE}
                        onClick={confirm}
                    >
                        {processing && <Spinner />}
                        Paksa pairing ulang
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
