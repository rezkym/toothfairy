import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import PhoneController from '@/actions/App/Http/Controllers/Settings/PhoneController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatPhone } from '@/lib/format-phone';
import { edit } from '@/routes/phone';
import { edit as editProfile } from '@/routes/profile';

/** Props bersama D-66: nomor awal dari `auth.user.phone` (format simpan `62…`, tampil `formatPhone` [D-282]); halaman tanpa props tambahan (D-68). */
type PageProps = {
    auth: { user: { phone: string } };
};

/** Setelah submit gagal, fokus pindah ke field error (design/04-components/01-buttons-forms.md §5); menunggu form selesai memproses. */
function FocusFirstError({
    errors,
    processing,
}: {
    errors: Partial<Record<string, string>>;
    processing: boolean;
}) {
    useEffect(() => {
        if (!processing && errors.phone) {
            document.getElementById('phone')?.focus();
        }
    }, [errors, processing]);

    return null;
}

/**
 * Kontrak [D-68, domains/01-auth-account/backend.md §1, §2]: PATCH `phone`, error key `phone`, sukses → profil + toast.
 * Dibuka setelah konfirmasi password kit. Teks halaman D-69.
 */
export default function Phone() {
    const { auth } = usePage<PageProps>().props;

    return (
        <>
            <Head title="Ubah nomor HP" />

            <div className="space-y-6">
                <header className="space-y-0.5">
                    {/* Ponsel: h1 ada di top bar (D-46); h1 ini hanya untuk ≥1024px agar tidak ada dua h1. */}
                    <h1 className="hidden text-xl font-semibold lg:block">
                        Ubah nomor HP
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Masukkan nomor HP baru Anda.
                    </p>
                </header>

                <Form
                    {...PhoneController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <FocusFirstError
                                errors={errors}
                                processing={processing}
                            />

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Nomor HP</Label>

                                <Input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    className="block w-full"
                                    defaultValue={formatPhone(auth.user.phone)}
                                    required
                                    inputMode="tel"
                                    autoComplete="tel"
                                    aria-invalid={
                                        errors.phone ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.phone
                                            ? 'phone-error phone-help'
                                            : 'phone-help'
                                    }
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

                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-phone-button"
                                >
                                    {processing && <Spinner />}
                                    Simpan nomor HP
                                </Button>

                                <Button asChild variant="outline">
                                    <Link
                                        href={editProfile()}
                                        data-test="cancel-phone-button"
                                    >
                                        Batal
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Phone.layout = {
    breadcrumbs: [
        {
            title: 'Profil',
            href: editProfile(),
        },
        {
            title: 'Ubah nomor HP',
            href: edit(),
        },
    ],
};
