import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppTopBar } from '@/components/app-top-bar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

// Harapan dari D-278 (3) dan design/03 §2.2: top bar desktop memuat satu nama klinik dari shared prop `name`.
vi.mock('@/hooks/use-mobile', () => ({
    useIsMobile: () => false,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/dashboard',
        props: { name: 'Klinik Gigi Dr. Edrizal', auth: { user: null } },
    }),
}));

afterEach(() => cleanup());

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
});
