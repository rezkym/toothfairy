import { RotateCw } from 'lucide-react';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format-date';

/** Bentuk props `connection` / `serviceError` halaman `admin/whatsapp` (03-system-design §2.2, D-202). */
export type WhatsappConnection = {
    state: 'connected' | 'disconnected' | 'needs_pairing';
    label: string;
};

export type WhatsappServiceError = { code: string; message: string };

export type WhatsappStatusCardProps = {
    connection: WhatsappConnection | null;
    qr: string | null;
    serviceError: WhatsappServiceError | null;
    checkedAt: string;
    timeZone: string;
    onReload: () => void;
    onPairingReset: () => void;
};

// Tone per WhatsappConnectionState = design/04 §5.2 (satu sumber).
const toneByState: Record<WhatsappConnection['state'], BadgeTone> = {
    connected: 'success',
    disconnected: 'danger',
    needs_pairing: 'warning',
};

/** Pemicu aksi merusak di halaman biasa = outline bertuliskan merah (design/04 §1). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/** Langkah pairing (teks D-203 a; sumber: https://faq.whatsapp.com/1317564962315842/). */
const PAIRING_STEPS = [
    'Buka WhatsApp di ponsel klinik.',
    'Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut.',
    'Ketuk Tautkan perangkat.',
    'Arahkan ponsel ke kode QR ini untuk memindainya.',
];

/**
 * Kartu "Status koneksi" `admin/whatsapp` (design/06 §5, D-202, teks D-203): badge `WhatsappConnectionState` + "Diperiksa
 * pada", "Muat ulang" (ghost) dan "Pairing ulang" (outline merah, hanya bila status Terhubung/Terputus). Galat layanan =
 * alert danger in-place berisi pesan server apa adanya. Saat perlu pairing: gambar QR (data URL dari props, tidak disimpan)
 * + langkah. Judul `#whatsapp-status-title` menjadi tujuan fokus bila tombol pemicu dialog sudah hilang.
 */
export function WhatsappStatusCard({
    connection,
    qr,
    serviceError,
    checkedAt,
    timeZone,
    onReload,
    onPairingReset,
}: WhatsappStatusCardProps) {
    const canResetPairing =
        connection !== null && connection.state !== 'needs_pairing';

    return (
        <section
            data-test="whatsapp-status-card"
            aria-labelledby="whatsapp-status-title"
        >
            <Card className="gap-4 rounded-2xl p-4 shadow-none md:p-5">
                <div className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div className="space-y-2">
                        <h2
                            id="whatsapp-status-title"
                            tabIndex={-1}
                            className="text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                        >
                            Status koneksi
                        </h2>
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            {connection !== null && (
                                <Badge
                                    data-test="whatsapp-connection-badge"
                                    tone={toneByState[connection.state]}
                                >
                                    {connection.label}
                                </Badge>
                            )}
                            <p
                                data-test="whatsapp-checked-at"
                                className="text-xs font-medium text-muted-foreground tabular-nums"
                            >
                                Diperiksa pada{' '}
                                {formatDateTime(checkedAt, timeZone)}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            data-test="whatsapp-reload-button"
                            className={CONTROL_SIZE}
                            onClick={onReload}
                        >
                            <RotateCw aria-hidden />
                            Muat ulang
                        </Button>
                        {canResetPairing && (
                            <Button
                                type="button"
                                variant="outline"
                                data-test="pairing-reset-button"
                                className={`${CONTROL_SIZE} ${DANGER_OUTLINE}`}
                                onClick={onPairingReset}
                            >
                                Pairing ulang
                            </Button>
                        )}
                    </div>
                </div>

                {serviceError !== null && (
                    <Alert variant="danger" data-test="whatsapp-service-error">
                        <AlertTitle>Status tidak dapat diperiksa</AlertTitle>
                        <AlertDescription>
                            {serviceError.message}
                        </AlertDescription>
                    </Alert>
                )}

                {connection?.state === 'disconnected' && (
                    <Alert
                        variant="warning"
                        data-test="whatsapp-disconnected-alert"
                    >
                        <AlertDescription>
                            WhatsApp klinik terputus. Layanan mencoba menyambung
                            kembali secara otomatis. Bila tetap terputus,
                            gunakan Pairing ulang.
                        </AlertDescription>
                    </Alert>
                )}

                {connection?.state === 'needs_pairing' &&
                    (qr === null ? (
                        <p
                            data-test="whatsapp-qr-waiting"
                            className="text-sm text-muted-foreground"
                        >
                            Kode QR belum tersedia. Tunggu beberapa detik, lalu
                            muat ulang halaman.
                        </p>
                    ) : (
                        <PairingQr qr={qr} />
                    ))}
            </Card>
        </section>
    );
}

/** QR (latar putih, padding 16, 256px) + langkah berurutan; ≥768px berdampingan, ponsel bertumpuk (D-203 d). */
function PairingQr({ qr }: { qr: string }) {
    return (
        <div
            data-test="whatsapp-pairing"
            className="flex flex-col gap-4 md:flex-row md:items-start md:gap-6"
        >
            <img
                data-test="whatsapp-qr"
                src={qr}
                alt="Kode QR untuk menautkan WhatsApp klinik"
                className="box-content size-64 shrink-0 rounded-2xl border border-border bg-card p-4 [image-rendering:pixelated]"
            />
            <div className="space-y-3">
                <h3 className="text-base font-semibold">Pindai kode QR</h3>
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
