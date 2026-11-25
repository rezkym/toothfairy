import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import PublicLayout from '@/layouts/public-layout';

// Harapan dari design/03 §1 (kerangka publik: top bar merek teks + "Masuk" + "Daftar akun" + lembar konten, D-281) dan D-107 butir 1.
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/jadwal',
        props: {
            name: 'Poli Gigi Klinik Dr. Edrizal Anis',
            auth: { user: null },
        },
    }),
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

afterEach(() => cleanup());

describe('PublicLayout (design/03 §1)', () => {
    it('top bar berisi merek ke beranda, "Masuk" dan "Daftar akun"', () => {
        render(
            <PublicLayout>
                <p>Isi halaman</p>
            </PublicLayout>,
        );

        const header = screen.getByRole('banner');

        expect(header.querySelector('a[href="/"]')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Masuk' }).getAttribute('href'),
        ).toBe('/login');
        expect(
            screen
                .getByRole('link', { name: 'Daftar akun' })
                .getAttribute('href'),
        ).toBe('/register');
    });

    it('D-281: merek = teks nama dari prop name tanpa ikon atau gambar', () => {
        render(
            <PublicLayout>
                <p>Isi halaman</p>
            </PublicLayout>,
        );

        const brand = screen.getByRole('banner').querySelector('a[href="/"]');

        expect(brand?.textContent).toBe('Poli Gigi Klinik Dr. Edrizal Anis');
        expect(brand?.querySelector('svg, img')).toBeNull();
    });

    it('isi halaman tampil di dalam main', () => {
        render(
            <PublicLayout>
                <p>Isi halaman</p>
            </PublicLayout>,
        );

        expect(screen.getByRole('main').textContent).toContain('Isi halaman');
    });
});
