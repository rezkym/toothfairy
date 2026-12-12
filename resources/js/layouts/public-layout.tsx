import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import { home, login, register } from '@/routes';

/**
 * Kerangka publik (design/03-layout-navigation.md §1, DL-43, D-107 butir 1, D-281): top bar sederhana — merek (teks nama klinik) ke beranda, "Masuk", "Daftar akun" —
 * lalu lembar konten. Sama untuk tamu maupun pengguna yang sudah login.
 */
export default function PublicLayout({ children }: { children: ReactNode }) {
    return (
        <div className="flex min-h-svh flex-col bg-app">
            <header
                data-test="public-top-bar"
                className="sticky top-0 z-20 bg-app"
            >
                <div className="mx-auto flex h-14 w-full max-w-7xl items-center gap-2 px-4 lg:h-16 lg:px-6">
                    <Link
                        href={home()}
                        className="flex min-h-11 min-w-0 items-center rounded-md outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:min-h-10"
                    >
                        <AppLogo />
                    </Link>
                    <nav className="ml-auto flex shrink-0 items-center gap-2">
                        <Button
                            asChild
                            variant="outline"
                            className="h-11 md:h-10"
                        >
                            <Link href={login()}>Masuk</Link>
                        </Button>
                        <Button asChild className="h-11 md:h-10">
                            <Link href={register()}>Daftar akun</Link>
                        </Button>
                    </nav>
                </div>
            </header>
            <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 lg:px-6">
                {children}
            </main>
        </div>
    );
}
