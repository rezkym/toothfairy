import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

import AppLayout from '@/layouts/app-layout';
import PublicLayout from '@/layouts/public-layout';

/**
 * Kerangka halaman galat (design/03-layout-navigation.md §8): pengguna login → kerangka aplikasi, selain itu kerangka publik. Alamat yang
 * tidak punya rute tidak melewati middleware `web`, jadi pengguna dianggap tamu (batasan OQ-35); tombol "Kembali ke
 * Beranda" tetap mengikuti sesi saat diklik.
 */
export function ErrorFrame({ children }: { children: ReactNode }) {
    const { auth } = usePage().props;
    const Frame = auth.user ? AppLayout : PublicLayout;

    return <Frame>{children}</Frame>;
}
