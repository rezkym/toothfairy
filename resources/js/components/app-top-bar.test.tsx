import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppTopBar } from '@/components/app-top-bar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

// Harapan dari D-278 (3) dan design/03-layout-navigation.md §2.2: top bar desktop memuat satu nama klinik dari shared prop `name`.
const mocks = vi.hoisted(() => ({
    isMobile: false,
    user: null as null | { id: number; name: string; roles: string[] },
}));

vi.mock('@/hooks/use-mobile', () => ({
    useIsMobile: () => mocks.isMobile,
}));

vi.mock('@/components/notifications/notification-bell', () => ({
    NotificationBell: () => null,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/dashboard',
        component: 'dashboard',
        props: { name: 'Klinik Gigi Dr. Edrizal', auth: { user: mocks.user } },
    }),
    router: { flushAll: vi.fn() },
    Link: ({ children }: { children: unknown }) => children,
}));

afterEach(() => {
    cleanup();
    mocks.isMobile = false;
    mocks.user = null;
});

function renderBar() {
    return render(
        <TooltipProvider>
            <SidebarProvider>
                <AppTopBar />
            </SidebarProvider>
        </TooltipProvider>,
    );
}

describe('AppTopBar — merek desktop (D-278 butir 3)', () => {
    it('menampilkan satu nama klinik dari prop name, tanpa teks dua baris lama', () => {
        render(
            <TooltipProvider>
                <SidebarProvider>
                    <AppTopBar />
                </SidebarProvider>
            </TooltipProvider>,
        );

        const bar = document.querySelector('[data-test="app-top-bar"]');

        expect(bar?.textContent).toBe('Klinik Gigi Dr. Edrizal');
        expect(bar?.textContent).not.toContain('Poli Gigi');
        expect(bar?.textContent).not.toContain('Edrizal Anis');
    });

    // Pengganti Browser AppShellTest "D-252: top bar desktop ..." (bagian teks): nama user ada di top bar desktop (design/03-layout-navigation.md §2.2).
    it('desktop: menu user menampilkan nama user di top bar', () => {
        mocks.user = { id: 1, name: 'Siti Aminah', roles: ['patient'] };
        renderBar();

        const bar = document.querySelector('[data-test="app-top-bar"]');

        expect(bar?.textContent).toContain('Siti Aminah');
        expect(bar?.textContent).toContain('Klinik Gigi Dr. Edrizal');
    });
});

describe('AppTopBar — ponsel (design/03-layout-navigation.md §3.2, D-46)', () => {
    // Pengganti Browser NestedMenuTest "D-260: Pengaturan akun petugas di ponsel ..." (bagian tombol "Buka menu").
    it('di bawah 1024px ada tombol "Buka menu" (sheet sidebar)', () => {
        mocks.isMobile = true;
        renderBar();

        expect(
            document.querySelector(
                '[data-test="app-top-bar"] [aria-label="Buka menu"]',
            ),
        ).not.toBeNull();
    });
});
