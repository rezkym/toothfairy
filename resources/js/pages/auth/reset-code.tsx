import { Form, Head, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/manual-code';

/** Flash khusus halaman ini: kode tidak berlaku lagi saat password disimpan (domains/01-auth-account/backend.md §5, D-204). */
type ResetCodeFlash = {
    resetExpired?: boolean;
};

/** Urutan field di layar; dipakai untuk memfokuskan field galat pertama (design/04-components/01-buttons-forms.md §5). */
const FIELD_ORDER = ['phone', 'code'] as const;
const CODE_LENGTH = 8;

function describedBy(...ids: Array<string | false | undefined>) {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
}

/**
 * Tampilan kode: spasi dibuang, huruf besar, maksimal 8 karakter (domains/01-auth-account/ui.md §4, domains/01-auth-account/backend.md §2, D-205). Tanpa atribut `maxlength` karena
 * browser memotong tempelan "K7M2 QX9P" sebelum spasinya dibuang. Server tetap menormalisasi (D-204).
 */
function normalizeCode(value: string): string {
    return value.replace(/\s+/g, '').toUpperCase().slice(0, CODE_LENGTH);
}

/** Setelah submit gagal, fokus pindah ke field galat pertama; menunggu form selesai memproses. */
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
 * `auth/reset-code` (domains/01-auth-account/ui.md §1, §4, AUTH-14, D-36; kontrak D-204; teks D-205): pemilik akun memasukkan Nomor HP + kode
 * reset dari petugas. `errors.code` = pesan netral (tidak membedakan nomor/kode/kedaluwarsa), `errors.phone` = format
 * nomor, `errors.throttle` = batas 5 percobaan/menit (alert warning, pola D-201), flash `resetExpired` = kode tidak
 * berlaku lagi saat password disimpan. Sukses → `auth/reset-password`. Kode tidak disimpan di URL/storage (04-security-privacy.md §Privasi (di layar)).
 */
export default function ResetCode() {
    const flash = usePage().flash as ResetCodeFlash;
    const [code, setCode] = useState('');

    return (
        <>
            <Head title="Masukkan kode reset" />

            <Form
                {...store.form()}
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
                            {flash.resetExpired === true && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        Waktu membuat password baru sudah habis.
                                        Minta kode baru ke petugas klinik.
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

                            <div className="grid gap-2">
                                <Label htmlFor="code">Kode reset</Label>
                                <Input
                                    id="code"
                                    type="text"
                                    name="code"
                                    required
                                    autoComplete="one-time-code"
                                    autoCapitalize="characters"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    value={code}
                                    onChange={(event) =>
                                        setCode(
                                            normalizeCode(event.target.value),
                                        )
                                    }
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
                                    className="text-sm text-muted-foreground"
                                >
                                    Kode berlaku 15 menit dan hanya bisa dipakai
                                    sekali.
                                </p>
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                disabled={processing}
                                data-test="verify-reset-code-button"
                            >
                                {processing && <Spinner />}
                                Lanjutkan
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

ResetCode.layout = {
    title: 'Masukkan kode reset',
    description: 'Masukkan kode reset yang diberikan petugas klinik.',
};
