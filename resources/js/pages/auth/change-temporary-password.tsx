import { Form, Head, Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { update } from '@/routes/temporary-password';

type Props = {
    passwordRules: string;
};

/** Urutan field di layar; dipakai untuk memfokuskan field error pertama (design/04-components/01-buttons-forms.md §5). */
const FIELD_ORDER = ['password', 'password_confirmation'] as const;

function describedBy(...ids: Array<string | false | undefined>) {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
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
 * Kontrak [D-62, domains/01-auth-account/backend.md §2, §7]: `errors.password` = aturan password / sama dengan password
 * sementara; `errors.throttle` = terkunci rate limit (sisa detik sudah di dalam pesan). Teks D-63.
 */
export default function ChangeTemporaryPassword({ passwordRules }: Props) {
    return (
        <>
            <Head title="Buat password baru" />

            <Form
                {...update.form()}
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
                            <Alert variant="info">
                                <AlertDescription>
                                    Akun Anda memakai password sementara. Buat
                                    password baru untuk melanjutkan.
                                </AlertDescription>
                            </Alert>

                            {errors.throttle && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        {errors.throttle}
                                    </AlertDescription>
                                </Alert>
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
                                    )}
                                />
                                <InputError
                                    id="password-error"
                                    message={errors.password}
                                />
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
                                data-test="change-temporary-password-button"
                            >
                                {processing && <Spinner />}
                                Simpan dan lanjutkan
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <div className="text-center text-sm">
                <Link
                    href={logout()}
                    as="button"
                    onClick={() => router.flushAll()}
                    className="rounded-sm text-muted-foreground underline underline-offset-4 outline-hidden hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                    data-test="temporary-logout-button"
                >
                    Keluar
                </Link>
            </div>
        </>
    );
}

ChangeTemporaryPassword.layout = {
    title: 'Buat password baru',
};
