import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { FamilyMemberChips } from '@/components/visits-history/family-member-chips';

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

const members = [
    { id: 3, name: 'Budi Pemilik' },
    { id: 4, name: 'Dodi Pemilik' },
];

// Harapan: domains/06-clinical-records/ui.md §2.7 `patient/visits/index` filter anggota keluarga (chip); kontrak `members` + `filters.patient`
// (`?patient={id}`, D-191 a); D-192 (c): tampil hanya bila >1 anggota, "Semua" pertama, terpilih `--primary-soft`.
describe('FamilyMemberChips (domains/06-clinical-records/ui.md §2.7, D-191 a, D-192 c)', () => {
    it('chip "Semua" lalu per anggota; tautan ke ?patient={id}; "Semua" aktif tanpa filter', () => {
        render(<FamilyMemberChips members={members} selected={null} />);

        const nav = screen.getByRole('navigation', {
            name: 'Saring anggota keluarga',
        });
        expect(nav.dataset.test).toBe('family-member-chips');
        const links = screen.getAllByRole('link');
        expect(links.map((link) => link.textContent)).toEqual([
            'Semua',
            'Budi Pemilik',
            'Dodi Pemilik',
        ]);
        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/visits',
            '/visits?patient=3',
            '/visits?patient=4',
        ]);
        expect(links[0].getAttribute('aria-current')).toBe('page');
        expect(links[0].className).toContain('bg-primary-soft');
        expect(links[1].getAttribute('aria-current')).toBeNull();
    });

    it('filter anggota terpilih: chip anggota itu yang aktif', () => {
        render(<FamilyMemberChips members={members} selected={4} />);

        expect(
            screen
                .getByRole('link', { name: 'Dodi Pemilik' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen
                .getByRole('link', { name: 'Semua' })
                .getAttribute('aria-current'),
        ).toBeNull();
    });

    it('satu anggota saja: tidak dirender', () => {
        const { container } = render(
            <FamilyMemberChips members={[members[0]]} selected={null} />,
        );

        expect(container.innerHTML).toBe('');
    });
});
