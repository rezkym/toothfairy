import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import ErrorPage from '@/pages/errors/show';

// Harapan dari design/03-layout-navigation.md §8 dan design/04-components/05-overlays-feedback.md §9 (halaman 403/404/500/503: judul, satu kalimat, tombol "Kembali ke Beranda"), design/05-ux-writing-galat.md §9
// (teks galat berbahasa Indonesia, netral), design/06-accessibility.md §Bahasa dan judul halaman, §Fokus keyboard (satu h1, judul halaman, fokus terlihat), design/04-components/01-buttons-forms.md §1 (satu tombol utama).
vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

// Kerangka (layout) diuji lewat Browser; di sini hanya isi halaman.
vi.mock('@/components/error-frame', () => ({
    ErrorFrame: ({ children }: { children: ReactNode }) => children,
}));

afterEach(() => cleanup());

const CASES = [
    [403, 'Akses ditolak', 'Anda tidak memiliki akses ke halaman ini.'],
    [
        404,
        'Halaman tidak ditemukan',
        'Halaman yang Anda cari tidak ada atau sudah dipindahkan.',
    ],
    [
        500,
        'Terjadi kesalahan',
        'Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi.',
    ],
    [
        503,
        'Layanan sedang tidak tersedia',
        'Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi.',
    ],
    [
        419,
        'Halaman kedaluwarsa',
        'Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.',
    ],
] as const;

describe('errors/show (OQ-35, design/03-layout-navigation.md §8)', () => {
    it.each(CASES)(
        'status %i: judul, satu kalimat, dan tombol "Kembali ke Beranda"',
        (status, title, message) => {
            render(
                <ErrorPage status={status} title={title} message={message} />,
            );

            expect(
                screen.getByRole('heading', { level: 1, name: title }),
            ).not.toBeNull();
            expect(screen.getByText(message)).not.toBeNull();
            expect(screen.getByText(String(status))).not.toBeNull();
            const link = screen.getByRole('link', {
                name: 'Kembali ke Beranda',
            });
            expect(link.getAttribute('href')).toBe('/');
        },
    );

    it('satu tombol utama (Kembali ke Beranda), bertarget sentuh >= 44px di ponsel', () => {
        render(<ErrorPage status={404} title="T" message="M" />);

        const link = screen.getByRole('link', { name: 'Kembali ke Beranda' });
        expect(link.getAttribute('data-variant')).toBe('default');
        expect(link.className).toContain('h-11');
        expect(screen.getAllByRole('link')).toHaveLength(1);
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('judul tab memuat judul galat', () => {
        render(
            <ErrorPage
                status={404}
                title="Halaman tidak ditemukan"
                message="M"
            />,
        );

        expect(document.querySelector('title')?.textContent).toBe(
            'Halaman tidak ditemukan',
        );
    });
});
