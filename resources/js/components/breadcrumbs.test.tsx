import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Breadcrumbs } from '@/components/breadcrumbs';

afterEach(cleanup);

// Harapan dari domains/04-booking/ui.md §2.3, §2.4 (breadcrumb "Beranda › Pendaftaran" dan "Pendaftaran › Ubah jadwal") [D-142, D-143] dan pola breadcrumb
// biasa: item sebelum yang terakhir = tautan ber-`href`; item terakhir = halaman sekarang (`aria-current="page"`), bukan tautan.
// Halaman mengisi item lewat `setLayoutProps` (diuji di test halaman); penampilannya dibuktikan di sini untuk semua halaman.
describe('Breadcrumbs (domains/04-booking/ui.md §2.3, §2.4, D-142, D-143)', () => {
    const items = [
        { title: 'Beranda', href: '/staff/dashboard' },
        { title: 'Pendaftaran', href: '/staff/appointments/30' },
        { title: 'Ubah jadwal', href: '/staff/walk-in/create' },
    ];

    it('item sebelum yang terakhir tampil sebagai tautan ber-href dengan judulnya, berurutan', () => {
        render(<Breadcrumbs breadcrumbs={items} />);

        const nav = screen.getByRole('navigation', { name: 'breadcrumb' });
        const links = Array.from(nav.querySelectorAll('a'));

        expect(
            links.map((link) => [link.textContent, link.getAttribute('href')]),
        ).toEqual([
            ['Beranda', '/staff/dashboard'],
            ['Pendaftaran', '/staff/appointments/30'],
        ]);
    });

    it('item terakhir adalah halaman sekarang: aria-current="page", bukan tautan, dan hanya satu', () => {
        render(<Breadcrumbs breadcrumbs={items} />);

        const nav = screen.getByRole('navigation', { name: 'breadcrumb' });
        const current = nav.querySelectorAll('[aria-current="page"]');

        expect(current).toHaveLength(1);
        expect(current[0].textContent).toBe('Ubah jadwal');
        expect(current[0].closest('a')).toBeNull();
        expect(current[0].getAttribute('href')).toBeNull();
    });

    it('tanpa item tidak merender breadcrumb', () => {
        render(<Breadcrumbs breadcrumbs={[]} />);

        expect(
            screen.queryByRole('navigation', { name: 'breadcrumb' }),
        ).toBeNull();
    });
});
