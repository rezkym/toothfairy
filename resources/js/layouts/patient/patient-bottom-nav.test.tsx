import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { PatientBottomNav } from '@/layouts/patient/patient-bottom-nav';

const mocks = vi.hoisted(() => ({ url: '/settings/profile' }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: mocks.url, props: {} }),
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

afterEach(() => {
    cleanup();
});

function renderAt(url: string) {
    mocks.url = url;

    return render(<PatientBottomNav />);
}

// design/03-layout-navigation.md §3 (DL-49) dan D-47 butir (1) dan (3).
describe('PatientBottomNav (DL-49, design/03-layout-navigation.md §3, D-47)', () => {
    // D-192 (a) [harapan lama "Beranda, Daftar, Keluarga, Akun" + "Riwayat tidak ada" diubah atas izin D-192 g]: lima tujuan.
    it('lima tujuan urutan design/03-layout-navigation.md §3: Beranda, Daftar, Keluarga, Riwayat, Akun', () => {
        renderAt('/settings/profile');

        const links = screen.getAllByRole('link');

        // D-118 butir 6: "Daftar" ditambahkan sebelum Keluarga; D-137: "Beranda" (patient/dashboard) paling kiri.
        expect(links.map((link) => link.textContent)).toEqual([
            'Beranda',
            'Daftar',
            'Keluarga',
            'Riwayat',
            'Akun',
        ]);
        expect(links[0].getAttribute('href')).toBe('/dashboard');
        expect(links[1].getAttribute('href')).toBe('/booking');
        expect(links[2].getAttribute('href')).toBe('/family-members');
        expect(links[3].getAttribute('href')).toBe('/visits');
        expect(links[4].getAttribute('href')).toBe('/settings/profile');
    });

    // D-192 (a): Riwayat aktif di daftar, detail kunjungan, dan halaman Kontrol (dicapai lewat tab Riwayat, design/03-layout-navigation.md §3).
    it.each(['/visits', '/visits/5', '/follow-ups'])(
        'Riwayat aktif di %s',
        (url) => {
            renderAt(url);

            expect(
                screen
                    .getByRole('link', { name: 'Riwayat' })
                    .getAttribute('aria-current'),
            ).toBe('page');
            expect(
                screen
                    .getByRole('link', { name: 'Keluarga' })
                    .getAttribute('aria-current'),
            ).toBeNull();
        },
    );

    it('D-137: Beranda aktif di /dashboard: aria-current="page" hanya pada Beranda', () => {
        renderAt('/dashboard');

        expect(
            screen
                .getByRole('link', { name: 'Beranda' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen
                .getByRole('link', { name: 'Daftar' })
                .getAttribute('aria-current'),
        ).toBeNull();
    });

    it('Keluarga aktif di /family-members: aria-current="page" hanya pada Keluarga', () => {
        renderAt('/family-members');

        expect(
            screen
                .getByRole('link', { name: 'Keluarga' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen
                .getByRole('link', { name: 'Akun' })
                .getAttribute('aria-current'),
        ).toBeNull();
    });

    it('bar menempel di bawah, latar --card, garis atas --border, tanpa bayangan, menghormati safe-area', () => {
        renderAt('/settings/profile');

        const nav = screen.getByRole('navigation');

        expect(nav.dataset.test).toBe('patient-bottom-nav');

        expect(nav.className).toContain('fixed');
        expect(nav.className).toContain('bottom-0');
        expect(nav.className).toContain('inset-x-0');
        expect(nav.className).toContain('bg-card');
        expect(nav.className).toContain('border-t');
        expect(nav.className).toContain('border-border');
        expect(nav.className).not.toMatch(/shadow/);
        expect(nav.className).toContain('pb-[env(safe-area-inset-bottom)]');

        // Tinggi bar 56px (design/02-design-tokens-ukuran.md §7.2) di atas area safe-area.
        expect(nav.querySelector('ul')?.className).toContain('h-14');
    });

    it('item aktif: aria-current="page", ikon & label --primary, penanda 2px selebar ikon di atas ikon', () => {
        renderAt('/settings/profile');

        const link = screen.getByRole('link', { name: 'Akun' });
        const marker = link.querySelector(
            '[data-test="bottom-nav-active-marker"]',
        );
        const icon = link.querySelector('svg');

        expect(link.getAttribute('aria-current')).toBe('page');
        expect(link.className).toContain('text-primary');
        expect(marker).not.toBeNull();
        expect(marker?.className).toContain('h-0.5');
        expect(marker?.className).toContain('w-5');
        expect(marker?.className).toContain('bg-primary');
        // Penanda berada sebelum (di atas) ikon.
        expect(
            marker!.compareDocumentPosition(icon!) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('item tidak aktif: tanpa aria-current, ikon & label --muted-foreground, tanpa penanda', () => {
        renderAt('/dashboard');

        const link = screen.getByRole('link', { name: 'Akun' });

        expect(link.getAttribute('aria-current')).toBeNull();
        expect(link.className).toContain('text-muted-foreground');
        expect(link.className).not.toContain('text-primary');
        expect(
            link.querySelector('[data-test="bottom-nav-active-marker"]'),
        ).toBeNull();
    });

    it('item: target sentuh ≥ 56×48px, ikon 20px, label 12px/500, fokus cincin --ring', () => {
        renderAt('/settings/profile');

        const link = screen.getByRole('link', { name: 'Akun' });

        expect(link.className).toContain('min-w-14');
        expect(link.className).toContain('min-h-12');
        expect(link.className).toContain('focus-visible:outline-solid');
        expect(link.className).toContain('focus-visible:outline-2');
        expect(link.className).toContain('focus-visible:outline-offset-2');
        expect(link.className).toContain('focus-visible:outline-ring');
        expect(link.className).not.toContain('ring-[3px]');
        expect(link.className).not.toContain('ring-ring/50');
        expect(link.querySelector('svg')?.getAttribute('class')).toContain(
            'size-5',
        );

        const label = screen.getByText('Akun');

        expect(label.className).toContain('text-xs');
        expect(label.className).toContain('font-medium');
    });
});
