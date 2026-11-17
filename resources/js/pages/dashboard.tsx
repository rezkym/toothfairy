import { Head, Link, setLayoutProps } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';

/** Props halaman keterangan (OQ-28, 03-system-design §2.2): alasan dan teks dari server (`lang/id/dashboard.php`). */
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
    // <1024px judul ada di top bar (D-46, breadcrumb terakhir); h1 di bawah hanya ≥1024px.
    setLayoutProps({ breadcrumbs: [{ title, href: dashboard() }] });

    return (
        <>
            <Head title={title} />

            <section
                data-test="no-access-page"
                className="mx-auto flex max-w-xl flex-col items-center gap-3 py-12 text-center md:py-16"
            >
                <h1 className="hidden text-2xl font-semibold break-words lg:block">
                    {title}
                </h1>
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
