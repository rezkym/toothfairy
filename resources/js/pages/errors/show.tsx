import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

import { ErrorFrame } from '@/components/error-frame';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

/** Props `errors/show` (OQ-35): hanya kode status, judul, dan satu kalimat dari `lang/id/errors.php`; tanpa pesan exception. */
type Props = {
    status: number;
    title: string;
    message: string;
};

/**
 * `errors/show` (design/03-layout-navigation.md §8, design/05-ux-writing-galat.md §9): halaman galat 403/404/500/503 — kode kecil, h1, satu kalimat, dan satu
 * tombol utama "Kembali ke Beranda" ke `/` (rute masuk yang sudah ada: tamu → login, pengguna login → beranda sesuai peran).
 */
export default function ErrorPage({ status, title, message }: Props) {
    return (
        <>
            <Head title={title} />

            <section
                data-test="error-page"
                className="mx-auto flex max-w-xl flex-col items-center gap-3 py-12 text-center md:py-16"
            >
                <p className="text-base font-medium text-muted-foreground tabular-nums">
                    {status}
                </p>
                <h1 className="text-2xl font-semibold break-words">{title}</h1>
                <p className="text-base break-words">{message}</p>
                <Button asChild className="mt-3 h-11 w-full md:h-10 md:w-auto">
                    <Link href={home()} data-test="error-home-link">
                        Kembali ke Beranda
                    </Link>
                </Button>
            </section>
        </>
    );
}

ErrorPage.layout = (page: ReactNode) => <ErrorFrame>{page}</ErrorFrame>;
