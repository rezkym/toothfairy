import { Form, Head } from '@inertiajs/react';
import { useEffect } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';

type Props = {
    passwordRules: string;
};

/** Urutan field di layar; dipakai untuk memfokuskan field error pertama (design/04-components/01-buttons-forms.md §5). */
const FIELD_ORDER = [
    'current_password',
    'password',
    'password_confirmation',
] as const;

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

/** Kontrak [D-66/D-73, domains/01-auth-account/backend.md §7]; teks halaman D-67. `errors.throttle` = terkunci, alert warning. */
export default function Security({ passwordRules }: Props) {
    return (
        <>
            <Head title="Keamanan" />

            <div className="space-y-6">
                <header className="space-y-0.5">
                    {/* Ponsel: h1 ada di top bar (D-46); h1 ini hanya untuk ≥1024px agar tidak ada dua h1. */}
                    <h1 className="hidden text-xl font-semibold lg:block">
                        Keamanan
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Gunakan password yang panjang dan sulit ditebak.
                    </p>
                </header>

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <FocusFirstError
                                errors={errors}
                                processing={processing}
                            />

                            {errors.throttle && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        {errors.throttle}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    Password saat ini
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    name="current_password"
                                    required
                                    className="block w-full"
                                    autoComplete="current-password"
                                    aria-invalid={
                                        errors.current_password
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.current_password
                                            ? 'current_password-error'
                                            : undefined
                                    }
                                />

                                <InputError
                                    id="current_password-error"
                                    message={errors.current_password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password baru</Label>

                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    className="block w-full"
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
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

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Ulangi password
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    className="block w-full"
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    aria-invalid={
                                        errors.password_confirmation
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.password_confirmation
                                            ? 'password_confirmation-error'
                                            : undefined
                                    }
                                />

                                <InputError
                                    id="password_confirmation-error"
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="update-password-button"
                            >
                                {processing && <Spinner />}
                                Simpan password
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Keamanan',
            href: edit(),
        },
    ],
};
