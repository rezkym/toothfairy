import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { WhatsappNumber } from '@/components/admin/whatsapp-number-table';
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
import * as branches from '@/routes/admin/whatsapp/branches';
import * as main from '@/routes/admin/whatsapp/main';

type Session = Pick<WhatsappNumber, 'name' | 'branch' | 'session'>;
export type SessionAction = 'reset' | 'destroy';

function confirmation({ branch, name }: Session, action: SessionAction) {
    if (action === 'reset') {
        return {
            label: 'Sambung ulang',
            title: branch
                ? `Sambung ulang WhatsApp ${name}?`
                : 'Sambung ulang nomor utama?',
            description: branch
                ? 'Tautan WhatsApp cabang ini akan diputus sehingga pesan cabang ini menunggu di antrean sampai kode QR baru dipindai.'
                : 'Tautan WhatsApp nomor utama akan diputus sehingga kode OTP dan pesan lain yang memakai nomor utama tidak terkirim sampai kode QR baru dipindai.',
        };
    }
    return {
        label: 'Hapus sesi',
        title: branch
            ? `Hapus sesi WhatsApp ${name}?`
            : 'Hapus sesi WhatsApp nomor utama?',
        description: branch
            ? 'Pesan cabang ini yang masih menunggu akan ditutup gagal, cabang kembali ke Belum diatur, dan pesan baru memakai nomor utama.'
            : 'Tautan nomor utama akan dihapus dan kode QR baru disiapkan sehingga kode OTP dan pesan lain yang memakai nomor utama tidak terkirim sampai kode QR baru dipindai.',
    };
}

export function WhatsappSessionDialog({
    row,
    action,
    onClose,
    trigger,
}: {
    row: Session;
    action: SessionAction;
    onClose: () => void;
    trigger?: HTMLElement | null;
}) {
    const back = useRef<HTMLButtonElement>(null);
    const [processing, setProcessing] = useState(false);
    const { title, description, label } = confirmation(row, action);

    function confirm() {
        setProcessing(true);
        const options = { preserveScroll: true, onFinish: onClose };
        const { branch } = row;
        if (action === 'reset') {
            router.post(
                branch ? branches.reset.url(branch.id) : main.reset.url(),
                {},
                options,
            );
        } else {
            router.delete(
                branch ? branches.destroy.url(branch.id) : main.destroy.url(),
                options,
            );
        }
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
                            : document.getElementById('whatsapp-reload')
                        )?.focus({ preventScroll: true });
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle className="pr-6 wrap-anywhere">
                        {title}
                    </DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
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
                        variant="destructive"
                        disabled={processing}
                        onClick={confirm}
                    >
                        {processing && <Spinner />}
                        {label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
