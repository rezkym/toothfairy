import { CircleCheck, RotateCw, TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';

/** Bentuk props `connection` / `serviceError` halaman `admin/whatsapp` (domains/11-admin-settings/backend.md §5, D-202). */
export type WhatsappConnection = {
    state: 'connected' | 'disconnected' | 'needs_pairing';
    label: string;
};

export type WhatsappServiceError = { code: string; message: string };

/** Akun pengirim (D-241 butir 2): `phone` format domains/12-whatsapp-service/spec.md §6 atau null bila tidak diketahui; null seluruhnya bila tidak terhubung. */
export type WhatsappAccount = { phone: string | null; name: string | null };

/** Ringkasan Sehat/Bermasalah dari server (MT-T11.2-02); `label` dan `reason_label` dipakai apa adanya. */
export type WhatsappSummary =
    | { status: 'healthy'; label: string; reason: null; reason_label: null }
    | {
          status: 'problem';
          label: string;
          reason: 'disconnected' | 'needs_pairing' | 'unreachable';
          reason_label: string;
      };

/** Pengiriman OTP gagal 24 jam terakhir (OQ-29): keterangan saja, tidak mengubah status. */
export type WhatsappDeliveryFailures = {
    count: number;
    last_failed_at: string | null;
};

export type WhatsappStatusCardProps = {
    connection: WhatsappConnection | null;
    account: WhatsappAccount | null;
    summary: WhatsappSummary;
    deliveryFailures: WhatsappDeliveryFailures;
    qr: string | null;
    serviceError: WhatsappServiceError | null;
    checkedAt: string;
    timeZone: string;
    onReload: () => void;
    onPairingReset: () => void;
};

// Tone per WhatsappConnectionState = design/04-components/02-cards-alerts-badges.md §8.2 (satu sumber).
const toneByState: Record<WhatsappConnection['state'], BadgeTone> = {
    connected: 'success',
    disconnected: 'danger',
    needs_pairing: 'warning',
};

/** Pemicu aksi merusak di halaman biasa = outline bertuliskan merah (design/04-components/01-buttons-forms.md §1). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/** Langkah pairing (teks D-203 a; sumber: https://faq.whatsapp.com/1317564962315842/). */
const PAIRING_STEPS = [
    'Buka WhatsApp di ponsel klinik.',
    'Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut.',
    'Ketuk Tautkan perangkat.',
    'Arahkan ponsel ke kode QR ini untuk memindainya.',
];

/**
 * Kartu "Status koneksi" `admin/whatsapp` (domains/11-admin-settings/ui.md §2, D-202, teks D-203): badge `WhatsappConnectionState` + "Diperiksa
 * pada", "Muat ulang" (ghost) dan "Pairing ulang" (outline merah, hanya bila status Terhubung/Terputus). Galat layanan =
 * alert danger in-place berisi pesan server apa adanya. Saat perlu pairing: gambar QR (data URL dari props, tidak disimpan)
 * + langkah. Judul `#whatsapp-status-title` menjadi tujuan fokus bila tombol pemicu dialog sudah hilang.
 */
export function WhatsappStatusCard({
    connection,
    account,
    summary,
    deliveryFailures,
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
            <Card>
                <div className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div className="space-y-2">
                        <h2
                            id="whatsapp-status-title"
                            tabIndex={-1}
                            className="text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                        >
                            Status koneksi
                        </h2>
                        <SummaryStatus summary={summary} />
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
                                className={DANGER_OUTLINE}
                                onClick={onPairingReset}
                            >
                                Pairing ulang
                            </Button>
                        )}
                    </div>
                </div>

                {account !== null && <SenderAccount account={account} />}

                <p
                    data-test="whatsapp-delivery-failures"
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    {failuresText(deliveryFailures, timeZone)}
                </p>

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

/** Status besar berupa teks (ikon hanya pendukung, aria-hidden); tanpa live region karena halaman tidak polling. */
function SummaryStatus({ summary }: { summary: WhatsappSummary }) {
    const healthy = summary.status === 'healthy';
    const Icon = healthy ? CircleCheck : TriangleAlert;

    return (
        <div className="space-y-1">
            <p
                data-test="whatsapp-summary"
                className={`flex items-center gap-2 text-2xl font-bold ${
                    healthy
                        ? 'text-success-foreground'
                        : 'text-danger-foreground'
                }`}
            >
                <Icon aria-hidden className="size-6 shrink-0" />
                {summary.label}
            </p>
            {summary.reason_label !== null && (
                <p
                    data-test="whatsapp-summary-reason"
                    className="text-sm text-foreground"
                >
                    Alasan: {summary.reason_label}
                </p>
            )}
        </div>
    );
}

const UNKNOWN = 'tidak diketahui';

/** Nomor pengirim terformat `formatPhone` (D-282; nomor klinik sendiri, simpan `62…` domains/12-whatsapp-service/spec.md §6) dan nama akun; null → "tidak diketahui". */
function SenderAccount({ account }: { account: WhatsappAccount }) {
    return (
        <dl
            data-test="whatsapp-account"
            className="grid gap-x-6 gap-y-2 border-t border-rule pt-4 text-sm md:grid-cols-[auto_1fr]"
        >
            <dt className="text-muted-foreground">Nomor pengirim</dt>
            <dd
                data-test="whatsapp-account-phone"
                className="font-medium break-words tabular-nums"
            >
                {account.phone === null ? UNKNOWN : formatPhone(account.phone)}
            </dd>
            <dt className="text-muted-foreground">Nama akun</dt>
            <dd
                data-test="whatsapp-account-name"
                className="font-medium break-words"
            >
                {account.name ?? UNKNOWN}
            </dd>
        </dl>
    );
}

function failuresText(
    failures: WhatsappDeliveryFailures,
    timeZone: string,
): string {
    if (failures.count === 0 || failures.last_failed_at === null) {
        return 'Tidak ada pengiriman OTP gagal dalam 24 jam terakhir.';
    }

    return `${failures.count} pengiriman OTP gagal dalam 24 jam terakhir · terakhir ${formatDateTime(failures.last_failed_at, timeZone)}`;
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
