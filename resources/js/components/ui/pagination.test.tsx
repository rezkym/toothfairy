import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Pagination } from '@/components/ui/pagination';

afterEach(() => {
    cleanup();
});

describe('Pagination (design/04-components/04-data-table.md §Paginasi)', () => {
    it('D-294: nav berlabel, merender isi, dan meneruskan atribut pemanggil', () => {
        render(
            <Pagination
                aria-label="Halaman daftar persetujuan"
                data-test="approval-pagination"
            >
                <span>Halaman 1</span>
            </Pagination>,
        );

        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar persetujuan',
        });

        expect(nav.getAttribute('data-slot')).toBe('pagination');
        expect(nav.getAttribute('data-test')).toBe('approval-pagination');
        expect(nav.textContent).toBe('Halaman 1');
    });

    it('tanpa warna mentah atau hex', () => {
        render(<Pagination aria-label="Halaman daftar persetujuan" />);
        const tokens = Array.from(screen.getByRole('navigation').classList);
        const rawColor =
            /(^|:)(text|bg|border|ring|outline)-(white|black|(slate|gray|zinc|neutral|red|green|blue|pink)-\d+)/;

        expect(
            tokens.filter(
                (token) =>
                    rawColor.test(token) || /#[0-9a-fA-F]{3,8}/.test(token),
            ),
        ).toEqual([]);
    });
});
