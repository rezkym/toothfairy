import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AuditLogPagination } from '@/components/admin/audit-log-pagination';
import type { AuditLogPaginationMeta } from '@/components/admin/audit-log-options';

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

// Harapan: design/04 §7.1 ("Daftar penuh": paginasi di bawah dengan rentang), kontrak D-218 (`pagination` 20/halaman, query
// `log_name`/`causer`/`date_from`/`date_to`/`page`), keputusan D-219 (a): rentang "{from}–{to} dari {total} catatan", aria-label
// "Halaman daftar audit log", "Sebelumnya"/"Berikutnya", hanya bila > 1 halaman, tautan membawa filter.
const NONE = { log_name: null, causer: null, date_from: null, date_to: null };

function meta(
    overrides: Partial<AuditLogPaginationMeta> = {},
): AuditLogPaginationMeta {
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

    expect(parsed.pathname).toBe('/admin/audit-log');

    return Object.fromEntries(parsed.searchParams);
}

describe('AuditLogPagination (D-219 a)', () => {
    it('tidak dirender bila hanya satu halaman atau kosong', () => {
        const { container, rerender } = render(
            <AuditLogPagination
                pagination={meta({ last_page: 1, total: 5, to: 5 })}
                filters={NONE}
            />,
        );
        expect(container.innerHTML).toBe('');

        rerender(
            <AuditLogPagination
                pagination={meta({
                    last_page: 1,
                    total: 0,
                    from: null,
                    to: null,
                })}
                filters={NONE}
            />,
        );
        expect(container.innerHTML).toBe('');
    });

    it('halaman pertama: rentang, "Sebelumnya" nonaktif, "Berikutnya" ke page 2 dengan filter terjaga', () => {
        render(
            <AuditLogPagination
                pagination={meta()}
                filters={{ ...NONE, log_name: 'auth', causer: 'Budi' }}
            />,
        );

        expect(
            screen.getByRole('navigation', {
                name: 'Halaman daftar audit log',
            }),
        ).not.toBeNull();
        expect(screen.getByText('1–20 dari 32 catatan')).not.toBeNull();

        const prev = screen.getByText('Sebelumnya').closest('button');

        expect(prev?.disabled).toBe(true);
        expect(
            query(
                screen
                    .getByText('Berikutnya')
                    .closest('a')!
                    .getAttribute('href'),
            ),
        ).toEqual({ log_name: 'auth', causer: 'Budi', page: '2' });
    });

    it('halaman terakhir: "Sebelumnya" ke halaman 1 tanpa param page, "Berikutnya" nonaktif', () => {
        render(
            <AuditLogPagination
                pagination={meta({ current_page: 2, from: 21, to: 32 })}
                filters={{
                    ...NONE,
                    date_from: '2026-11-01',
                    date_to: '2026-11-14',
                }}
            />,
        );

        expect(screen.getByText('21–32 dari 32 catatan')).not.toBeNull();
        expect(
            query(
                screen
                    .getByText('Sebelumnya')
                    .closest('a')!
                    .getAttribute('href'),
            ),
        ).toEqual({ date_from: '2026-11-01', date_to: '2026-11-14' });
        expect(screen.getByText('Berikutnya').closest('button')?.disabled).toBe(
            true,
        );
    });
});
