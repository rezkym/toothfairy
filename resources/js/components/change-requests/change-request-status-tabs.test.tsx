import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ChangeRequestStatusTabs } from '@/components/change-requests/change-request-status-tabs';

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

// Harapan: domains/06-clinical-records/ui.md §2.5 (filter status = tab tautan `Menunggu | Selesai`), design/03-layout-navigation-tab.md §7 (tab ber-URL, `<nav>` +
// `aria-current="page"`, pill aktif `--tab-active`), kontrak D-176 (`status=pending|completed`), teks D-177 b.
afterEach(() => cleanup());

describe('ChangeRequestStatusTabs (D-176, D-177)', () => {
    it('nav "Status permintaan perubahan" berisi Menunggu lalu Selesai dengan URL status', () => {
        render(<ChangeRequestStatusTabs status="pending" />);

        const nav = screen.getByRole('navigation', {
            name: 'Status permintaan perubahan',
        });
        const links = [...nav.querySelectorAll('a')];
        expect(links.map((link) => link.textContent)).toEqual([
            'Menunggu',
            'Selesai',
        ]);
        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/staff/change-requests?status=pending',
            '/staff/change-requests?status=completed',
        ]);
    });

    it.each([
        ['pending', 'Menunggu'],
        ['completed', 'Selesai'],
    ] as const)(
        'status %s: tab aktif ber-aria-current dan pill --tab-active',
        (status, label) => {
            render(<ChangeRequestStatusTabs status={status} />);

            const active = screen.getByRole('link', { name: label });
            expect(active.getAttribute('aria-current')).toBe('page');
            expect(active.className).toContain('bg-tab-active');
            const others = [...document.querySelectorAll('nav a')].filter(
                (link) => link !== active,
            );
            expect(others[0].getAttribute('aria-current')).toBeNull();
            expect(others[0].className).not.toContain('bg-tab-active');
        },
    );
});
