import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { TooltipProvider } from '@/components/ui/tooltip';
import PatientLayout from '@/layouts/patient-layout';

const mocks = vi.hoisted(() => ({ isMobile: true }));

vi.mock('@/hooks/use-mobile', () => ({
    useIsMobile: () => mocks.isMobile,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/settings/profile',
        props: {
            name: 'Poli Gigi',
            sidebarOpen: true,
            auth: {
                user: {
                    id: 1,
                    name: 'Siti Aminah',
                    roles: ['patient'],
                    permissions: ['appointments.book-own'],
                },
            },
        },
    }),
    router: { flushAll: vi.fn() },
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        as: _as,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
        as?: string;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

afterEach(() => {
    cleanup();
});

function renderLayout(isMobile: boolean) {
    mocks.isMobile = isMobile;

    return render(
        <TooltipProvider>
            <PatientLayout
                breadcrumbs={[
                    { title: 'Pengaturan', href: '/settings/profile' },
                    { title: 'Profil', href: '/settings/profile' },
                ]}
            >
                <p>Isi halaman</p>
            </PatientLayout>
        </TooltipProvider>,
    );
}

// design/03-layout-navigation.md §1 dan §3 (DL-49), D-46 butir (3), D-47 butir (1) dan (3).
describe('PatientLayout (DL-49, design/03-layout-navigation.md §3, D-47)', () => {
    it('<1024px: top bar 56px berisi h1 nama halaman 20px/600 tanpa merek, menu akun, isi, dan bottom nav', () => {
        renderLayout(true);

        const topBar = document.querySelector('[data-test="patient-top-bar"]');
        const heading = screen.getByRole('heading', { level: 1 });

        expect(topBar).not.toBeNull();
        expect(topBar?.className).toContain('h-14');
        expect(topBar?.className).toContain('bg-app');
        expect(heading.textContent).toBe('Profil');
        expect(heading.className).toContain('text-xl');
        expect(heading.className).toContain('font-semibold');
        expect(topBar?.textContent).not.toContain('Poli Gigi');
        expect(
            topBar?.querySelector('[data-test="user-menu-trigger"]'),
        ).not.toBeNull();
        expect(screen.getByText('Isi halaman')).not.toBeNull();
        expect(screen.getByRole('navigation')).not.toBeNull();
        expect(screen.getByRole('link', { name: 'Akun' })).not.toBeNull();
    });

    it('<1024px: tidak memakai sidebar/sheet petugas', () => {
        renderLayout(true);

        expect(screen.queryByRole('button', { name: 'Buka menu' })).toBeNull();
        expect(document.querySelector('[data-sidebar="sidebar"]')).toBeNull();
    });

    it('≥1024px: memakai kerangka aplikasi (design/03-layout-navigation.md §2) tanpa bottom nav', () => {
        renderLayout(false);

        expect(
            document.querySelector('[data-test="app-top-bar"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="patient-top-bar"]'),
        ).toBeNull();
        expect(screen.queryByRole('link', { name: 'Akun' })).toBeNull();
        // design/03-layout-navigation.md §3 dan DL-57 (a): ≥1024px pasien memakai sidebar dengan grup "Pasien".
        expect(screen.getByRole('link', { name: 'Keluarga' })).not.toBeNull();
        expect(screen.getByText('Isi halaman')).not.toBeNull();
    });
});

// D-139 butir 7b: `backHref` opsional diteruskan layout ke top bar ponsel; kerangka desktop tidak memakainya.
describe('PatientLayout backHref (design/03-layout-navigation.md §3, D-139)', () => {
    function renderWithBack(isMobile: boolean) {
        mocks.isMobile = isMobile;

        return render(
            <TooltipProvider>
                <PatientLayout
                    breadcrumbs={[
                        { title: 'Beranda', href: '/dashboard' },
                        { title: 'Pendaftaran BK-1', href: '/appointments/1' },
                    ]}
                    backHref="/dashboard"
                >
                    <p>Isi halaman</p>
                </PatientLayout>
            </TooltipProvider>,
        );
    }

    it('<1024px: top bar menampilkan tombol Kembali ke backHref', () => {
        renderWithBack(true);

        expect(
            screen.getByRole('link', { name: 'Kembali' }).getAttribute('href'),
        ).toBe('/dashboard');
    });

    it('≥1024px: tidak ada tombol Kembali (breadcrumb di kerangka aplikasi)', () => {
        renderWithBack(false);

        expect(
            document.querySelector('[data-test="patient-top-bar-back"]'),
        ).toBeNull();
    });

    it('tanpa backHref: top bar ponsel tidak memiliki tombol Kembali', () => {
        renderLayout(true);

        expect(screen.queryByRole('link', { name: 'Kembali' })).toBeNull();
    });
});
