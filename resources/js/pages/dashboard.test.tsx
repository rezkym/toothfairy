import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import Dashboard from '@/pages/dashboard';

// OQ-28, D-241 butir 1 (MT-T10.6-01, jalur M11, D-247): halaman keterangan akun yang belum bisa memakai aplikasi; teks dari server.
vi.mock('@inertiajs/react', () => ({
    setLayoutProps: vi.fn(),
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

afterEach(() => cleanup());

const CASES = [
    [
        'no_branch',
        'Belum ada cabang',
        'Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin.',
    ],
    [
        'no_role',
        'Belum ada peran',
        'Akun Anda belum memiliki peran. Hubungi Superadmin.',
    ],
    [
        'no_access',
        'Belum ada akses',
        'Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin.',
    ],
] as const;

describe('dashboard (halaman keterangan, OQ-28)', () => {
    it.each(CASES)(
        '%s: judul h1, satu kalimat dari server, dan satu tautan "Pengaturan akun"',
        (reason, title, message) => {
            render(
                <Dashboard reason={reason} title={title} message={message} />,
            );

            expect(
                screen.getByRole('heading', { level: 2, name: title }),
            ).not.toBeNull();
            expect(screen.getByText(message)).not.toBeNull();
            expect(
                screen.getByRole('link', { name: 'Pengaturan akun' }),
            ).not.toBeNull();
        },
    );

    it('tanpa pola placeholder kit (PlaceholderPattern) dan tanpa tombol utama filled', () => {
        render(
            <Dashboard reason="no_role" title="Belum ada peran" message="M" />,
        );

        expect(document.querySelector('pattern')).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Pengaturan akun' })
                .getAttribute('data-variant'),
        ).not.toBe('default');
    });
});
