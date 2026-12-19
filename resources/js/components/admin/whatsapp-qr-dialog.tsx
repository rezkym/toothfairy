import { router } from '@inertiajs/react';
import type { WhatsappNumber } from '@/components/admin/whatsapp-number-table';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { show } from '@/routes/admin/whatsapp';

export type WhatsappServiceError = { code: string; message: string };
export type WhatsappPairing = {
    session: string;
    name: string;
    state: WhatsappNumber['state'] | null;
    qr: string | null;
};

export function WhatsappServiceAlert({
    error,
}: {
    error: WhatsappServiceError;
}) {
    return (
        <Alert variant="danger">
            <AlertTitle>Status tidak dapat diperiksa</AlertTitle>
            <AlertDescription>{error.message}</AlertDescription>
        </Alert>
    );
}

/** Langkah pairing (teks D-203 a; sumber: https://faq.whatsapp.com/1317564962315842/). */
const PAIRING_STEPS = [
    'Buka WhatsApp di ponsel klinik.',
    'Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut.',
    'Ketuk Tautkan perangkat.',
    'Arahkan ponsel ke kode QR ini untuk memindainya.',
];

function PairingQr({ qr, label }: { qr: string; label: string }) {
    return (
        <div
            data-test="whatsapp-pairing"
            className="flex flex-col items-center gap-4"
        >
            <img
                data-test="whatsapp-qr"
                src={qr}
                alt={`Kode QR untuk menautkan WhatsApp ${label}`}
                className="box-content size-64 shrink-0 rounded-2xl border border-border bg-card p-4 [image-rendering:pixelated]"
            />
            <div className="space-y-3">
                <ol
                    data-test="whatsapp-pairing-steps"
                    className="list-decimal space-y-1 pl-5 text-base"
                >
                    {PAIRING_STEPS.map((step) => (
                        <li key={step}>{step}</li>
                    ))}
                </ol>
                <p className="text-sm text-muted-foreground">
                    Kode QR berganti secara berkala. Bila gagal dipindai, muat
                    ulang halaman ini.
                </p>
            </div>
        </div>
    );
}

function closeQr() {
    router.get(show.url(), {}, { preserveScroll: true });
}

export function WhatsappQrDialog({
    pairing,
    serviceError,
}: {
    pairing: WhatsappPairing;
    serviceError: WhatsappServiceError | null;
}) {
    const label = pairing.session === 'main' ? 'nomor utama' : pairing.name;
    const messages = {
        connected: `WhatsApp ${label} sudah tersambung.`,
        disconnected: `WhatsApp ${label} terputus. Layanan mencoba menyambung kembali secara otomatis. Bila tetap terputus, gunakan Sambung ulang.`,
        not_configured: `${label} belum punya sesi WhatsApp. Pilih Hubungkan untuk menyiapkan kode QR.`,
        needs_pairing:
            'Kode QR belum tersedia. Tunggu beberapa detik, lalu muat ulang halaman.',
    };
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) closeQr();
            }}
        >
            <DialogContent
                className="max-h-dvh overflow-y-auto"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    document
                        .getElementById('whatsapp-reload')
                        ?.focus({ preventScroll: true });
                }}
            >
                <DialogHeader>
                    <DialogTitle className="pr-6 wrap-anywhere">
                        Pindai kode QR WhatsApp {label}
                    </DialogTitle>
                </DialogHeader>
                <DialogDescription asChild>
                    <div>
                        {serviceError ? (
                            <WhatsappServiceAlert error={serviceError} />
                        ) : pairing.state === 'needs_pairing' && pairing.qr ? (
                            <PairingQr qr={pairing.qr} label={label} />
                        ) : (
                            pairing.state && messages[pairing.state]
                        )}
                    </div>
                </DialogDescription>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="whatsapp-qr-back"
                        onClick={closeQr}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => router.reload()}
                    >
                        Muat ulang
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
