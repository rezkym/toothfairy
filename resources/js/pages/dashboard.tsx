import { Head, Link, setLayoutProps } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';

/** Props halaman keterangan (OQ-28, domains/02-access-organization/backend.md §5): alasan dan teks dari server (`lang/id/dashboard.php`). */
type Props = {
    reason: 'no_branch' | 'no_role' | 'no_access';
    title: string;
    message: string;
};

/**
 * `dashboard` (OQ-28, D-241 butir 1, D-244 P1): halaman pertama akun yang belum bisa memakai aplikasi — Admin tanpa cabang,
 * akun tanpa role, atau akun berperan tanpa izin halaman. Judul + satu kalimat + satu tautan "Pengaturan akun" (outline;
 * tanpa tombol utama). Tidak memuat data lain.
 */
export default function Dashboard({ title, message }: Props) {
    // Nama halaman tetap "Dashboard" (D-46: <1024px di top bar, ≥1024px h1 di bawah); judul keterangan = h2 yang selalu tampil.
    setLayoutProps({
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    });

    return (
        <>
            <Head title={title} />

            <h1 className="hidden text-2xl font-semibold lg:block">
                Dashboard
            </h1>

            <section
                data-test="no-access-page"
                className="mx-auto flex max-w-xl flex-col items-center gap-3 py-12 text-center md:py-16"
            >
                <h2 className="text-2xl font-semibold break-words">{title}</h2>
                <p className="text-base break-words">{message}</p>
                <Button
                    asChild
                    variant="outline"
                    className="mt-3 h-11 w-full md:h-10 md:w-auto"
                >
                    <Link href={edit()} data-test="no-access-settings-link">
                        Pengaturan akun
                    </Link>
                </Button>
            </section>
        </>
    );
}
