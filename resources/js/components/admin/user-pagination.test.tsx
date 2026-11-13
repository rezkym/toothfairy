import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { UserPagination } from '@/components/admin/user-pagination';
import type { UserPaginationMeta } from '@/components/admin/user-options';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

afterEach(cleanup);

// Harapan: design/04 §7.1 ("Daftar penuh": paginasi di bawah dengan rentang "1–20 dari 32"), design/06 §5 + D-213 (g)
// (`pagination`, 20 per halaman, query `search`/`role`/`page`), teks baru D-214 (e) butir 3: "{from}–{to} dari {total}
// pengguna", aria-label "Halaman daftar pengguna", tombol "Sebelumnya"/"Berikutnya" (pola D-122), hanya bila > 1 halaman.
function meta(overrides: Partial<UserPaginationMeta> = {}): UserPaginationMeta {
    return {
        current_page: 1,
        last_page: 2,
        per_page: 20,
        total: 32,
        from: 1,
        to: 20,
        ...overrides,
    };
}

function query(href: string | null): Record<string, string> {
    expect(href).not.toBeNull();
    const parsed = new URL(href as string, 'http://localhost');

    expect(parsed.pathname).toBe('/admin/users');

    return Object.fromEntries(parsed.searchParams);
}

describe('UserPagination (D-214 a)', () => {
    it('tidak dirender bila hanya satu halaman atau daftar kosong', () => {
        const { container, rerender } = render(
            <UserPagination
                pagination={meta({ last_page: 1, total: 5, to: 5 })}
                filters={{ search: null, role: null }}
            />,
        );
        expect(container.innerHTML).toBe('');

        rerender(
            <UserPagination
                pagination={meta({
                    last_page: 1,
                    total: 0,
                    from: null,
                    to: null,
                })}
                filters={{ search: null, role: null }}
            />,
        );
        expect(container.innerHTML).toBe('');
    });

    it('halaman pertama: rentang, "Sebelumnya" nonaktif, "Berikutnya" ke page 2 dengan filter terjaga', () => {
        render(
            <UserPagination
                pagination={meta()}
                filters={{ search: 'Budi', role: 'assistant' }}
            />,
        );

        expect(
            screen.getByRole('navigation', {
                name: 'Halaman daftar pengguna',
            }),
        ).not.toBeNull();
        expect(screen.getByText('1–20 dari 32 pengguna')).not.toBeNull();
        expect(
            (
                screen.getByRole('button', {
                    name: 'Sebelumnya',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            query(
                screen
                    .getByRole('link', { name: 'Berikutnya' })
                    .getAttribute('href'),
            ),
        ).toEqual({ search: 'Budi', role: 'assistant', page: '2' });
    });

    it('halaman terakhir: "Berikutnya" nonaktif, "Sebelumnya" ke page 1 tanpa parameter page', () => {
        render(
            <UserPagination
                pagination={meta({
                    current_page: 2,
                    from: 21,
                    to: 32,
                })}
                filters={{ search: null, role: null }}
            />,
        );

        expect(screen.getByText('21–32 dari 32 pengguna')).not.toBeNull();
        expect(
            (
                screen.getByRole('button', {
                    name: 'Berikutnya',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            query(
                screen
                    .getByRole('link', { name: 'Sebelumnya' })
                    .getAttribute('href'),
            ),
        ).toEqual({});
    });
});
