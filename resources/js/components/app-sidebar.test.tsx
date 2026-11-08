import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppSidebar } from '@/components/app-sidebar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

const mocks = vi.hoisted(() => ({
    user: null as null | { roles: string[]; permissions: string[] },
}));

vi.mock('@/hooks/use-mobile', () => ({
    useIsMobile: () => false,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/dashboard',
        props: {
            name: 'Poli Gigi',
            sidebarOpen: true,
            clinicTimezone: 'Asia/Jakarta',
            auth: {
                user: mocks.user && { id: 1, name: 'Siti', ...mocks.user },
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

function renderSidebar(user: { roles: string[]; permissions: string[] }) {
    mocks.user = user;

    return render(
        <TooltipProvider>
            <SidebarProvider>
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );
}

// DL-57 (a), D-73, design/03 §2.1 (grup "Pasien (desktop)"), 03-system-design §2.2.
describe('AppSidebar grup Pasien (DL-57 a, D-73)', () => {
    it('pasien dengan izin appointments.book-own melihat grup Pasien berisi hanya Keluarga', () => {
        renderSidebar({
            roles: ['patient'],
            permissions: ['appointments.book-own'],
        });

        expect(screen.getByText('Pasien')).not.toBeNull();

        const link = screen.getByRole('link', { name: 'Keluarga' });

        expect(link.getAttribute('href')).toBe('/family-members');

        for (const label of ['Beranda', 'Daftar', 'Riwayat', 'Kontrol']) {
            expect(screen.queryByText(label)).toBeNull();
        }
    });

    it('pasien tanpa izin appointments.book-own tidak melihat grup Pasien', () => {
        renderSidebar({ roles: ['patient'], permissions: [] });

        expect(screen.queryByText('Pasien')).toBeNull();
        expect(screen.queryByRole('link', { name: 'Keluarga' })).toBeNull();
    });

    it('izin book-own tanpa role patient tidak cukup', () => {
        renderSidebar({
            roles: ['assistant'],
            permissions: ['appointments.book-own'],
        });

        expect(screen.queryByText('Pasien')).toBeNull();
        expect(screen.queryByRole('link', { name: 'Keluarga' })).toBeNull();
    });

    it('petugas tidak melihat grup Pasien', () => {
        renderSidebar({ roles: ['doctor'], permissions: [] });

        expect(screen.queryByText('Pasien')).toBeNull();
    });
});
