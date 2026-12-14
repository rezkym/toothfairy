import { Form, Head } from '@inertiajs/react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { splitSecondsMessage, useCountdown } from '@/hooks/use-countdown';
import { store } from '@/routes/password/new';

/** Props tepat dari `OtpPasswordResetController::showReset` (domains/01-auth-account/backend.md §5, D-200). */
type Props = {
    passwordRules: string;
};

/** Urutan field di layar; dipakai untuk memfokuskan field error pertama (design/04-components/01-buttons-forms.md §5). */
const FIELD_ORDER = ['password', 'password_confirmation'] as const;

function describedBy(...ids: Array<string | false | undefined>) {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
}

/**
 * Teks bantuan aturan password dari `passwordRules` (string mesin "minlength: 8;") agar tidak ada dua sumber
 * aturan [D-201]; bila tidak terbaca, teks bantuan tidak ditampilkan.
 */
function passwordHelp(passwordRules: string): string | undefined {
    const match = /minlength:\s*(\d+)/.exec(passwordRules);

    return match ? `Minimal ${match[1]} karakter.` : undefined;
}

/** Setelah submit gagal, fokus pindah ke field error pertama; menunggu form selesai memproses. */
function FocusFirstError({
    errors,
    processing,
}: {
    errors: Partial<Record<string, string>>;
    processing: boolean;
}) {
    useEffect(() => {
        if (processing) {
            return;
        }

        const field = FIELD_ORDER.find((name) => errors[name]);

        if (field) {
            document.getElementById(field)?.focus();
        }
    }, [errors, processing]);

    return null;
}

/**
 * Peringatan batas per menit: angka detik dari kalimat server berjalan mundur tiap detik dan peringatan hilang di 0 (D-593, domains/01-auth-account/ui.md §5).
 * Teks tetap satu sumber (`lang/id/auth.php`); "{n} detik." tidak terpecah baris. Isi dibungkus satu paragraf agar kalimat mengalir; kalimat diumumkan sekali saat peringatan muncul lewat `role="status"`, sedangkan span angka `aria-live="off"` agar angka yang berubah tiap detik tidak diumumkan.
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
 * Kontrak [D-200, domains/01-auth-account/backend.md §2, §5]: `errors.password` = aturan password/konfirmasi; sukses → sesi akun dibuka (Auth::login), ke dashboard dengan toast
 * success (domains/01-auth-account/ui.md §5); token OTP tidak berlaku → `auth/forgot-password` dengan alert `resetExpired`. Teks D-201 (pola D-63).
 * Dipakai ulang alur kode reset manual (D-204): kode tidak berlaku saat disimpan → `auth/reset-code` + `resetExpired`.
 * `errors.throttle` membatasi IP sementara pada kedua jalur tanpa menutup form (domains/01-auth-account/backend.md §7).
 */
export default function ResetPassword({ passwordRules }: Props) {
    const help = passwordHelp(passwordRules);

    return (
        <>
            <Head title="Buat password baru" />

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                        />
                        <div className="grid gap-4">
                            {errors.throttle && (
                                <MinuteThrottleAlert
                                    key={errors.throttle}
                                    message={errors.throttle}
                                />
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="password">Password baru</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoFocus
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                    aria-describedby={describedBy(
                                        errors.password && 'password-error',
                                        help && 'password-help',
                                    )}
                                />
                                <InputError
                                    id="password-error"
                                    message={errors.password}
                                />
                                {help && (
                                    <p
                                        id="password-help"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {help}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Ulangi password
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    aria-invalid={
                                        errors.password_confirmation
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={describedBy(
                                        errors.password_confirmation &&
                                            'password_confirmation-error',
                                    )}
                                />
                                <InputError
                                    id="password_confirmation-error"
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                disabled={processing}
                                data-test="reset-password-button"
                            >
                                {processing && <Spinner />}
                                Simpan password
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Buat password baru',
};
