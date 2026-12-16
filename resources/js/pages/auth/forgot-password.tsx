import { Form, Head, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import TextLink, { TEXT_LINK_CLASS } from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { manualCode } from '@/routes/password';
import { cn } from '@/lib/utils';
import { request } from '@/routes/password/otp';

/** Flash khusus halaman ini (domains/01-auth-account/backend.md §5, D-199/D-200). */
type ForgotPasswordFlash = {
    deliveryProblem?: boolean;
    resetExpired?: boolean;
};

/** Kontak bantuan klinik apa adanya seperti tersimpan (domains/11-admin-settings/spec.md §4.A.2a, D-611). */
type HelpContact = {
    help_contact_phone: string | null;
    help_contact_hours: string | null;
};

/** `tel:` tanpa spasi dan tanda hubung; `+` di depan dipertahankan (domains/01-auth-account/ui.md §4). */
function telHref(phone: string): string {
    return `tel:${phone.replace(/[\s-]/g, '')}`;
}

function describedBy(...ids: Array<string | false | undefined>) {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
}

/** Setelah submit gagal, fokus pindah ke field Nomor HP bila formatnya tidak valid (design/04-components/01-buttons-forms.md §5). */
function FocusPhoneError({
    error,
    processing,
}: {
    error?: string;
    processing: boolean;
}) {
    useEffect(() => {
        if (!processing && error) {
            document.getElementById('phone')?.focus();
        }
    }, [error, processing]);

    return null;
}

/**
 * Kontrak [D-199, domains/01-auth-account/backend.md §2, §7]: sukses → `auth/verify-otp` + toast netral; `errors.phone` = format salah;
 * `errors.throttle` = jeda/batas permintaan (sisa detik di dalam pesan); flash `deliveryProblem` = layanan WhatsApp
 * bermasalah (OPS-08); flash `resetExpired` = token password baru tidak berlaku (D-200). Teks D-201. Link ke
 * `auth/reset-code` untuk kode reset dari klinik (D-36, D-205).
 */
export default function ForgotPassword() {
    const page = usePage<{ helpContact: HelpContact }>();
    const flash = page.flash as ForgotPasswordFlash;
    const helpPhone = page.props.helpContact.help_contact_phone;
    const helpHours = page.props.helpContact.help_contact_hours;

    return (
        <>
            <Head title="Lupa password" />

            <Form
                {...request.form()}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusPhoneError
                            error={errors.phone}
                            processing={processing}
                        />
                        <div className="grid gap-4">
                            {flash.deliveryProblem === true && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        {helpPhone === null ? (
                                            'Sistem gagal mengirim Kode OTP. Hubungi petugas klinik.'
                                        ) : (
                                            <span>
                                                Sistem gagal mengirim Kode OTP.
                                                Hubungi bantuan klinik:{' '}
                                                <a
                                                    href={telHref(helpPhone)}
                                                    className={cn(
                                                        TEXT_LINK_CLASS,
                                                        'whitespace-nowrap',
                                                    )}
                                                >
                                                    {helpPhone}
                                                </a>
                                                .
                                                {helpHours !== null && (
                                                    <>
                                                        {' '}
                                                        <span className="block">
                                                            Jam layanan:{' '}
                                                            {helpHours}
                                                        </span>
                                                    </>
                                                )}
                                            </span>
                                        )}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {flash.resetExpired === true && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        Waktu membuat password baru sudah habis.
                                        Minta kode baru di bawah ini.
                                    </AlertDescription>
                                </Alert>
                            )}

                            {errors.throttle && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        {errors.throttle}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Nomor HP</Label>
                                <Input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    required
                                    autoFocus
                                    inputMode="tel"
                                    autoComplete="tel"
                                    aria-invalid={
                                        errors.phone ? true : undefined
                                    }
                                    aria-describedby={describedBy(
                                        errors.phone && 'phone-error',
                                        'phone-help',
                                    )}
                                />
                                <InputError
                                    id="phone-error"
                                    message={errors.phone}
                                />
                                <p
                                    id="phone-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Contoh: 0812 3456 7890
                                </p>
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                disabled={processing}
                                data-test="request-otp-button"
                            >
                                {processing && <Spinner />}
                                Kirim kode
                            </Button>
                        </div>

                        {/* Jalur reset manual [D-36, domains/01-auth-account/ui.md §4]: pemilik akun yang menerima kode dari petugas klinik. */}
                        <div className="text-center text-sm">
                            <TextLink href={manualCode()}>
                                Punya kode reset dari klinik?
                            </TextLink>
                        </div>

                        {/* Kontak bantuan tetap (domains/01-auth-account/ui.md §4); disembunyikan saat alert gagal kirim sudah memuat nomor yang sama. */}
                        {flash.deliveryProblem !== true && (
                            <p
                                className="text-center text-sm break-words text-muted-foreground"
                                data-test="help-contact"
                            >
                                {helpPhone === null ? (
                                    'Butuh bantuan? Hubungi petugas klinik.'
                                ) : (
                                    <>
                                        Butuh bantuan? Hubungi bantuan klinik:{' '}
                                        <a
                                            href={telHref(helpPhone)}
                                            className={cn(
                                                TEXT_LINK_CLASS,
                                                'whitespace-nowrap',
                                            )}
                                        >
                                            {helpPhone}
                                        </a>
                                        .
                                        {helpHours !== null && (
                                            <>
                                                {' '}
                                                <span className="block">
                                                    Jam layanan: {helpHours}
                                                </span>
                                            </>
                                        )}
                                    </>
                                )}
                            </p>
                        )}
                    </>
                )}
            </Form>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Lupa password',
    description: 'Masukkan nomor HP akun Anda. Kode dikirim lewat WhatsApp.',
};
