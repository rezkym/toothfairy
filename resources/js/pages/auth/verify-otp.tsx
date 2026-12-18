import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import {
    OtpDeliveryFailedAlert,
    type HelpContact,
} from '@/components/password-reset/otp-delivery-failed-alert';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    formatCountdown,
    splitSecondsMessage,
    useCountdown,
} from '@/hooks/use-countdown';
import { POLLING_INTERVAL_FAST_MS, usePolling } from '@/hooks/use-polling';
import { request } from '@/routes/password';
import { store } from '@/routes/password/otp/verify';
import { otpDelivery as otpDeliveryRoute } from '@/routes/polling/password-reset';

/** Hasil kirim Kode OTP yang sama bentuknya untuk semua nomor (D-805, D-809). */
type OtpDelivery = { state: 'sending' | 'sent' | 'failed' };

/** Props tepat dari `OtpPasswordResetController::showVerify` (domains/01-auth-account/backend.md §5, D-199/D-200, D-814). */
type Props = {
    maskedPhone: string;
    resendAfterSeconds: number;
    remainingAttempts: number;
    codeExpired: boolean;
    otpDelivery: OtpDelivery;
    helpContact: HelpContact;
};

function describedBy(...ids: Array<string | false | undefined>) {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
}

/** Setelah kode salah, fokus kembali ke field kode (design/04-components/01-buttons-forms.md §5). */
function FocusCodeError({
    error,
    processing,
}: {
    error?: string;
    processing: boolean;
}) {
    useEffect(() => {
        if (!processing && error) {
            document.getElementById('code')?.focus();
        }
    }, [error, processing]);

    return null;
}

/**
 * Terkunci/kedaluwarsa (domains/01-auth-account/ui.md §5): alert danger + "Minta kode baru" sebagai satu-satunya aksi. Kirim ulang tanpa
 * mengetik nomor tidak didukung backend (props hanya nomor tersamar), jadi tombol menuju `auth/forgot-password` [D-201].
 */
function CodeUnavailable({ message }: { message: string }) {
    return (
        <div className="grid gap-4">
            <Alert variant="danger">
                <AlertDescription>{message}</AlertDescription>
            </Alert>
            <Button asChild className="mt-2 w-full">
                <Link href={request()} data-test="request-new-otp-link">
                    Minta kode baru
                </Link>
            </Button>
        </div>
    );
}

/**
 * Hasil kirim Kode OTP di atas isian (domains/01-auth-account/ui.md §5, keputusan user 18 Des 2026 B2, D-814): sedang mengirim = alert info dengan
 * spinner tersembunyi (alert sudah `role="status"`) dan indikator kesegaran; terkirim = teks netral yang sama untuk semua nomor; gagal =
 * alert gagal kirim bersama Lupa password. Pemeriksaan berkala berhenti begitu hasil final.
 */
function OtpDeliveryAlert({
    initial,
    helpContact,
}: {
    initial: OtpDelivery;
    helpContact: HelpContact;
}) {
    const { clinicTimezone } = usePage().props;
    const [settled, setSettled] = useState(initial.state !== 'sending');
    const polling = usePolling<OtpDelivery>(
        otpDeliveryRoute.url(),
        POLLING_INTERVAL_FAST_MS,
        { enabled: !settled, initialData: initial },
    );
    const state = polling.data?.state ?? initial.state;

    // Hasil final (terkirim/gagal) menghentikan pemeriksaan berkala; disesuaikan saat render, bukan lewat efek.
    if (state !== 'sending' && !settled) {
        setSettled(true);
    }

    if (state === 'failed') {
        return (
            <OtpDeliveryFailedAlert
                helpContact={helpContact}
                data-test="otp-delivery"
            />
        );
    }

    if (state === 'sent') {
        return (
            <Alert variant="info" data-test="otp-delivery">
                <AlertDescription>
                    Jika nomor terdaftar, kode dikirim lewat WhatsApp.
                </AlertDescription>
            </Alert>
        );
    }

    return (
        <div className="grid gap-2">
            <Alert variant="info" data-test="otp-delivery">
                <AlertDescription className="flex items-center gap-2">
                    <Spinner aria-hidden />
                    Sedang mengirim kode…
                </AlertDescription>
            </Alert>
            <FreshnessIndicator
                lastUpdatedAt={polling.lastUpdatedAt}
                isStale={polling.isStale}
                timeZone={clinicTimezone}
                onRetry={polling.refresh}
            />
        </div>
    );
}

/** "Kirim ulang dalam 0:59" lalu link "Kirim ulang kode" ke `auth/forgot-password` (domains/01-auth-account/ui.md §5, D-201). */
function ResendCode({ initialSeconds }: { initialSeconds: number }) {
    const seconds = useCountdown(initialSeconds);

    return (
        <div className="text-center text-sm text-muted-foreground">
            {seconds > 0 ? (
                <p data-test="otp-resend-countdown" className="tabular-nums">
                    Kirim ulang dalam {formatCountdown(seconds)}
                </p>
            ) : (
                <TextLink href={request()}>Kirim ulang kode</TextLink>
            )}
        </div>
    );
}

/**
 * Peringatan batas per menit: angka detik dari kalimat server berjalan mundur tiap detik dan peringatan hilang di 0 (D-593, domains/01-auth-account/ui.md §5).
 * Teks tetap satu sumber (`lang/id/otp.php`); "{n} detik." tidak terpecah baris. Isi dibungkus satu paragraf agar kalimat mengalir; kalimat diumumkan sekali saat peringatan muncul lewat `role="status"`, sedangkan span angka `aria-live="off"` agar angka yang berubah tiap detik tidak diumumkan.
 */
function MinuteThrottleAlert({ message }: { message: string }) {
    const parts = splitSecondsMessage(message);
    const seconds = useCountdown(parts?.seconds ?? 0);

    if (parts && seconds === 0) {
        return null;
    }

    return (
        <Alert variant="warning">
            <AlertDescription>
                {parts ? (
                    <p>
                        {parts.before}
                        <span className="whitespace-nowrap" aria-live="off">
                            {seconds}
                            {parts.after}
                        </span>
                    </p>
                ) : (
                    message
                )}
            </AlertDescription>
        </Alert>
    );
}

/**
 * Kontrak [D-199/D-200, domains/01-auth-account/backend.md §2, §7]: `errors.code` = kode salah/format salah (pesan netral);
 * `errors.throttle` mengunci kode. `errors.minute_throttle` hanya membatasi IP sementara sehingga form tetap tersedia.
 * Sukses → `auth/reset-password`. Teks D-201, D-592.
 */
export default function VerifyOtp({
    maskedPhone,
    resendAfterSeconds,
    remainingAttempts,
    codeExpired,
    otpDelivery,
    helpContact,
}: Props) {
    // Deskripsi kartu memuat nomor tersamar dari server (design/05-ux-writing.md §15.3, D-815); nomor asli tidak pernah dikirim ke halaman.
    setLayoutProps({
        description: `Masukkan kode dari WhatsApp nomor ${maskedPhone}.`,
    });

    return (
        <>
            <Head title="Verifikasi kode" />

            {codeExpired && (
                <CodeUnavailable message="Kode sudah tidak berlaku. Minta kode baru." />
            )}

            {!codeExpired && (
                <Form
                    {...store.form()}
                    resetOnSuccess={['code']}
                    disableWhileProcessing
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) =>
                        remainingAttempts === 0 || errors.throttle ? (
                            <CodeUnavailable
                                message={
                                    errors.throttle ??
                                    'Terlalu banyak percobaan. Minta kode baru.'
                                }
                            />
                        ) : (
                            <>
                                <FocusCodeError
                                    error={errors.code}
                                    processing={processing}
                                />
                                <div className="grid gap-4">
                                    {errors.minute_throttle && (
                                        <MinuteThrottleAlert
                                            key={errors.minute_throttle}
                                            message={errors.minute_throttle}
                                        />
                                    )}
                                    <OtpDeliveryAlert
                                        initial={otpDelivery}
                                        helpContact={helpContact}
                                    />
                                    <div className="grid gap-2">
                                        <Label htmlFor="code">Kode OTP</Label>
                                        <Input
                                            id="code"
                                            type="text"
                                            name="code"
                                            required
                                            autoFocus
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            maxLength={6}
                                            className="h-11 text-center text-2xl tracking-widest tabular-nums md:h-10 md:text-2xl"
                                            aria-invalid={
                                                errors.code ? true : undefined
                                            }
                                            aria-describedby={describedBy(
                                                errors.code && 'code-error',
                                                'code-help',
                                            )}
                                        />
                                        <InputError
                                            id="code-error"
                                            message={errors.code}
                                        />
                                        <p
                                            id="code-help"
                                            className="text-sm text-muted-foreground tabular-nums"
                                        >
                                            Sisa percobaan: {remainingAttempts}.
                                        </p>
                                    </div>

                                    <Button
                                        type="submit"
                                        className="mt-2 w-full"
                                        disabled={processing}
                                        data-test="verify-otp-button"
                                    >
                                        {processing && <Spinner />}
                                        Verifikasi
                                    </Button>
                                </div>

                                <ResendCode
                                    initialSeconds={resendAfterSeconds}
                                />
                            </>
                        )
                    }
                </Form>
            )}
        </>
    );
}

VerifyOtp.layout = {
    title: 'Verifikasi kode',
};
