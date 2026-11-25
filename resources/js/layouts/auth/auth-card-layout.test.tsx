import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import AuthCardLayout from '@/layouts/auth/auth-card-layout';

// Harapan dari D-278 (3) dan design/06 §1: merek di atas kartu = satu nama klinik dari shared prop `name`.
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/login',
        props: { name: 'Klinik Gigi Dr. Edrizal', auth: { user: null } },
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

describe('AuthCardLayout — merek (D-278 butir 3)', () => {
    it('merek berisi satu nama dari prop name, tanpa teks dua baris lama', () => {
        render(
            <AuthCardLayout title="Masuk">
                <p>Isi</p>
            </AuthCardLayout>,
        );

        const brand = document.querySelector('[data-test="auth-brand"]');

        expect(brand?.textContent).toBe('Klinik Gigi Dr. Edrizal');
        expect(brand?.querySelectorAll('span')).toHaveLength(1);
        expect(screen.queryByText('Poli Gigi')).toBeNull();
        expect(screen.queryByText('Klinik Dr. Edrizal Anis')).toBeNull();
    });

    it('merek tetap tautan ke beranda', () => {
        render(
            <AuthCardLayout title="Masuk">
                <p>Isi</p>
            </AuthCardLayout>,
        );

        expect(
            document
                .querySelector('[data-test="auth-brand"]')
                ?.getAttribute('href'),
        ).toBe('/');
    });
});
