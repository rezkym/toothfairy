import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { PatientTopBar } from '@/layouts/patient/patient-top-bar';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/appointments/7',
        props: {
            auth: { user: { id: 1, name: 'Siti Aminah', roles: ['patient'] } },
        },
    }),
    router: { flushAll: vi.fn() },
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

// design/03-layout-navigation.md §3: "Halaman detail menampilkan tombol kembali (chevron) di kiri h1"; prop opsional `backHref` (D-139
// butir 7b) sehingga halaman pasien lain tidak berubah; target sentuh ≥44px (design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh), cincin fokus D-114.
describe('PatientTopBar pemicu menu akun (D-252, MT-T12.1-03)', () => {
    it('avatar berupa Button kit ikon bulat 44px (kelas dasar Button kit hadir)', () => {
        render(<PatientTopBar title="Beranda" />);

        const trigger = document.querySelector(
            '[data-test="user-menu-trigger"]',
        );

        expect(trigger?.className).toContain('[&_svg]:shrink-0');
        expect(trigger?.className).toContain('rounded-full');
        expect(trigger?.className).toContain('md:size-11');
    });
});

describe('PatientTopBar tombol kembali (design/03-layout-navigation.md §3, D-139)', () => {
    it('tanpa backHref: tidak ada tautan kembali (halaman pasien lain tidak berubah)', () => {
        render(<PatientTopBar title="Beranda" />);

        expect(screen.queryByRole('link', { name: 'Kembali' })).toBeNull();
        expect(
            document.querySelector('[data-test="patient-top-bar-back"]'),
        ).toBeNull();
    });

    it('dengan backHref: tautan "Kembali" berikon chevron, 44×44px, di kiri h1', () => {
        render(
            <PatientTopBar
                title="Pendaftaran BK-20261110-0001"
                backHref="/dashboard"
            />,
        );

        const back = screen.getByRole('link', { name: 'Kembali' });
        const heading = screen.getByRole('heading', { level: 1 });

        expect(back.getAttribute('href')).toBe('/dashboard');
        expect(back.dataset.test).toBe('patient-top-bar-back');
        expect(back.dataset.slot).toBe('button');
        expect(back.className).toContain('size-11');
        expect(back.className).toContain('md:size-11');
        expect(back.className).toContain('focus-visible:outline-ring');
        expect(back.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
        // Urutan DOM = urutan visual: tombol kembali sebelum h1.
        expect(
            back.compareDocumentPosition(heading) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });
});

// Usulan menu Opsi 1b (D-259, D-264): "Akun" sudah ada di bottom nav, jadi avatar pasien ponsel hanya berisi nama + "Keluar".
describe('PatientTopBar menu avatar (Opsi 1b, D-264)', () => {
    it('berisi nama dan Keluar, tanpa Pengaturan akun', () => {
        render(<PatientTopBar title="Beranda" />);

        fireEvent.keyDown(
            document.querySelector(
                '[data-test="user-menu-trigger"]',
            ) as Element,
            { key: 'Enter' },
        );

        expect(screen.getByRole('menuitem', { name: 'Keluar' })).not.toBeNull();
        expect(screen.queryByText('Pengaturan akun')).toBeNull();
    });
});
