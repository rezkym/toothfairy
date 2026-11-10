import { Form, Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ConsentTextBody from '@/components/consents/consent-text-body';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    consentText: {
        title: string;
        body: string;
        version: number;
    };
};

/** Urutan field di layar; dipakai untuk memfokuskan field error pertama (design/04 §2.1). */
const FIELD_ORDER = [
    'name',
    'phone',
    'password',
    'password_confirmation',
    'consent_accepted',
] as const;

function describedBy(...ids: Array<string | false | undefined>) {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
}

/**
 * Setelah submit gagal, fokus pindah ke field error pertama (design/04 §2.1).
 * Dijalankan setelah form selesai memproses karena form `inert` selama memproses.
 */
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

export default function Register({ passwordRules, consentText }: Props) {
    const [consentAccepted, setConsentAccepted] = useState(false);

    return (
        <>
            <Head title="Daftar akun" />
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
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nama lengkap</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    name="name"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                    aria-describedby={describedBy(
                                        errors.name && 'name-error',
                                    )}
                                />
                                <InputError
                                    id="name-error"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Nomor HP</Label>
                                <Input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    required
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

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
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

                            <div className="grid gap-2">
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="consent_accepted"
                                        name="consent_accepted"
                                        value="1"
                                        checked={consentAccepted}
                                        onCheckedChange={(checked) =>
                                            setConsentAccepted(checked === true)
                                        }
                                        className="mt-0.5"
                                        aria-invalid={
                                            errors.consent_accepted
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy(
                                            errors.consent_accepted &&
                                                'consent_accepted-error',
                                        )}
                                    />
                                    <div className="grid gap-1 text-sm">
                                        <Label
                                            htmlFor="consent_accepted"
                                            className="block leading-normal font-normal"
                                        >
                                            Saya telah membaca dan menyetujui{' '}
                                            <strong className="font-semibold">
                                                {consentText.title}
                                            </strong>{' '}
                                            Poli Gigi Klinik Dr. Edrizal Anis.
                                        </Label>
                                        <Dialog>
                                            <DialogTrigger asChild>
                                                <button
                                                    type="button"
                                                    className="justify-self-start rounded-sm font-medium text-primary underline underline-offset-4 outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                                                >
                                                    Baca selengkapnya
                                                </button>
                                            </DialogTrigger>
                                            <DialogContent>
                                                <DialogHeader>
                                                    <DialogTitle className="pr-6">
                                                        {consentText.title}
                                                    </DialogTitle>
                                                    <DialogDescription>
                                                        Versi{' '}
                                                        {consentText.version}
                                                    </DialogDescription>
                                                </DialogHeader>
                                                <div className="max-h-96 overflow-y-auto">
                                                    <ConsentTextBody
                                                        body={consentText.body}
                                                        className="max-w-prose text-base text-foreground"
                                                    />
                                                </div>
                                                <DialogFooter>
                                                    <DialogClose asChild>
                                                        <Button variant="outline">
                                                            Kembali
                                                        </Button>
                                                    </DialogClose>
                                                </DialogFooter>
                                            </DialogContent>
                                        </Dialog>
                                    </div>
                                </div>
                                <InputError
                                    id="consent_accepted-error"
                                    message={errors.consent_accepted}
                                />
                            </div>

                            <div className="mt-2 grid gap-2">
                                <Button
                                    type="submit"
                                    className="w-full"
                                    disabled={!consentAccepted || processing}
                                    aria-describedby={describedBy(
                                        !consentAccepted &&
                                            'register-submit-help',
                                    )}
                                    data-test="register-user-button"
                                >
                                    {processing && <Spinner />}
                                    Daftar akun
                                </Button>
                                {!consentAccepted && (
                                    <p
                                        id="register-submit-help"
                                        className="text-center text-sm text-muted-foreground"
                                    >
                                        Centang persetujuan di atas untuk
                                        melanjutkan.
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            Sudah punya akun?{' '}
                            <TextLink href={login()}>Masuk</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Daftar akun',
    description: 'Isi data berikut untuk membuat akun pasien.',
};
