import { Form, Head } from '@inertiajs/react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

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
 * Kontrak login [D-60/D-73, domains/01-auth-account/backend.md §7]: `errors.credentials` = kredensial salah;
 * `errors.phone` = nomor tidak valid; `errors.throttle` = terkunci rate limit (sisa detik sudah di dalam pesan).
 */
export default function Login() {
    return (
        <>
            <Head title="Masuk" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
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
                            {errors.throttle ? (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        {errors.throttle}
                                    </AlertDescription>
                                </Alert>
                            ) : (
                                errors.credentials && (
                                    <Alert variant="danger">
                                        <AlertDescription>
                                            {errors.credentials}
                                        </AlertDescription>
                                    </Alert>
                                )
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
                                    aria-describedby={
                                        errors.phone ? 'phone-error' : undefined
                                    }
                                />
                                <InputError
                                    id="phone-error"
                                    message={errors.phone}
                                />
                            </div>

                            <div className="grid gap-2">
                                {/* Link di kanan label Password (domains/01-auth-account/ui.md §3, D-201). */}
                                <div className="flex items-center justify-between gap-2">
                                    <Label htmlFor="password">Password</Label>
                                    <TextLink
                                        href={request()}
                                        className="text-sm"
                                    >
                                        Lupa password?
                                    </TextLink>
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="password-error"
                                    message={errors.password}
                                />
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                Masuk
                            </Button>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            Belum punya akun?{' '}
                            <TextLink href={register()}>Daftar</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Masuk',
    description: 'Masukkan nomor HP dan password Anda.',
};
