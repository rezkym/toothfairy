import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { PatientHistoryTabs } from '@/components/visits-history/patient-history-tabs';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        preserveScroll: _preserveScroll,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        preserveScroll?: boolean;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

afterEach(() => cleanup());

// Harapan: domains/06-clinical-records/ui.md §2.7 tab tautan `Kunjungan | Kontrol` di `patient/visits/index` dan `patient/follow-ups/index` [D-36],
// design/03-layout-navigation-tab.md §Tab pil (pill aktif `--tab-active` teks putih, nav berisi link `aria-current="page"`, D-91), D-192 (b).
describe('PatientHistoryTabs (domains/06-clinical-records/ui.md §2.7, design/03-layout-navigation-tab.md §Tab pil, D-192 b)', () => {
    it('dua tab tautan berurutan Kunjungan → /visits, Kontrol → /follow-ups; aktif = aria-current + pill', () => {
        render(<PatientHistoryTabs active="visits" />);

        const nav = screen.getByRole('navigation', { name: 'Riwayat' });
        expect(nav.dataset.test).toBe('patient-history-tabs');
        const links = screen.getAllByRole('link');
        expect(links.map((link) => link.textContent)).toEqual([
            'Kunjungan',
            'Kontrol',
        ]);
        expect(links[0].getAttribute('href')).toBe('/visits');
        expect(links[1].getAttribute('href')).toBe('/follow-ups');
        expect(links[0].getAttribute('aria-current')).toBe('page');
        expect(links[0].className).toContain('bg-tab-active');
        expect(links[1].getAttribute('aria-current')).toBeNull();
        expect(links[1].className).not.toContain('bg-tab-active');
    });

    it('di halaman Kontrol, tab Kontrol yang aktif', () => {
        render(<PatientHistoryTabs active="follow-ups" />);

        expect(
            screen
                .getByRole('link', { name: 'Kontrol' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen
                .getByRole('link', { name: 'Kunjungan' })
                .getAttribute('aria-current'),
        ).toBeNull();
    });
});
