import { Form, Head, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatPhone } from '@/lib/format-phone';
import { edit } from '@/routes/profile';
import { edit as editPhone } from '@/routes/phone';

/** Props bersama D-66: hanya nama dan HP yang dipakai halaman ini. */
type PageProps = {
    auth: { user: { name: string; phone: string } };
};

/**
 * Kontrak [D-66, domains/01-auth-account/backend.md §2, domains/02-access-organization/backend.md §5]: `auth.user.name`/`phone`; hanya `name` yang dikirim.
 * Teks halaman D-67; tombol "Ubah nomor HP" D-69 menuju konfirmasi password kit lalu `settings/phone` (D-68).
 */
export default function Profile() {
    const { auth } = usePage<PageProps>().props;

    return (
        <>
            <Head title="Profil" />

            <div className="space-y-6">
                <header className="space-y-0.5">
                    {/* Ponsel: h1 ada di top bar (D-46); h1 ini hanya untuk ≥1024px agar tidak ada dua h1. */}
                    <h1 className="hidden text-xl font-semibold lg:block">
                        Profil
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Perbarui nama Anda.
                    </p>
                </header>

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nama lengkap</Label>

                                <Input
                                    id="name"
                                    className="block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.name ? 'name-error' : undefined
                                    }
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
                                    className="block w-full bg-muted text-foreground"
                                    value={formatPhone(auth.user.phone)}
                                    readOnly
                                    autoComplete="tel"
                                />

                                <Button
                                    asChild
                                    variant="outline"
                                    className="w-fit"
                                >
                                    <Link
                                        href={editPhone()}
                                        data-test="change-phone-button"
                                    >
                                        Ubah nomor HP
                                    </Link>
                                </Button>
                            </div>

                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="update-profile-button"
                            >
                                {processing && <Spinner />}
                                Simpan
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profil',
            href: edit(),
        },
    ],
};
