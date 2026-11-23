import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { Pagination } from '@/components/ui/pagination';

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

afterEach(() => {
    cleanup();
});

// Harapan: design/04 §7.1 "Daftar penuh" (rentang "1–20 dari 32" di bawah tabel), D-255 (satu komponen paginasi
// menggantikan tiga komponen lama), perilaku tiga komponen lama (tampil hanya bila > 1 halaman, "Sebelumnya"/
// "Berikutnya", nonaktif bila tanpa tautan), design/07 §5 (nav berlabel, target sentuh 44px, fokus terlihat).
const meta = { last_page: 2, from: 1, to: 20, total: 21 };
const links = {
    prev: null,
    next: '/staff/approvals?doctor_id=3&page=2',
};

function renderPagination(
    overrides: Partial<Parameters<typeof Pagination>[0]> = {},
) {
    return render(
        <Pagination
            label="Halaman daftar persetujuan"
            meta={meta}
            links={links}
            {...overrides}
        />,
    );
}

describe('Pagination tampil (design/04 §7.1)', () => {
    it('menampilkan rentang "1–20 dari 21" tanpa kata benda', () => {
        renderPagination();

        expect(screen.getByText('1–20 dari 21')).toBeTruthy();
    });

    it('rentang halaman tengah memakai from/to dari server', () => {
        renderPagination({
            meta: { last_page: 3, from: 21, to: 40, total: 45 },
            links: { prev: '/x?page=1', next: '/x?page=3' },
        });

        expect(screen.getByText('21–40 dari 45')).toBeTruthy();
    });

    it('tidak tampil bila hanya satu halaman', () => {
        const { container } = renderPagination({
            meta: { last_page: 1, from: 1, to: 5, total: 5 },
        });

        expect(container.firstElementChild).toBeNull();
    });

    it('tidak tampil bila daftar kosong (from/to null)', () => {
        const { container } = renderPagination({
            meta: { last_page: 1, from: null, to: null, total: 0 },
        });

        expect(container.firstElementChild).toBeNull();
    });

    // D-273 (menjawab OQ-52): halaman di luar batas (mis. ?page=99) dikirim Laravel dengan from/to null dan last_page > 1;
    // paginasi tetap tampil supaya pengguna punya tautan keluar. Rentang memakai pola "x dari total" dengan nol baris.
    it('D-273: halaman di luar batas (last_page > 1, from/to null) tetap tampil dengan rentang "0 dari {total}"', () => {
        renderPagination({
            meta: { last_page: 3, from: null, to: null, total: 41 },
            links: { prev: '/x?page=98', next: null },
        });

        expect(screen.getByText('0 dari 41')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Sebelumnya' }).getAttribute('href'),
        ).toBe('/x?page=98');
        expect(
            screen.getByText('Berikutnya').closest('button')?.disabled,
        ).toBe(true);
    });

    it('nav berlabel dari prop (design/07 §5)', () => {
        renderPagination();

        expect(
            screen.getByRole('navigation', {
                name: 'Halaman daftar persetujuan',
            }),
        ).toBeTruthy();
    });

    it('rentang memakai tabular-nums dan teks abu token', () => {
        renderPagination();
        const classes = screen.getByText('1–20 dari 21').classList;

        expect(classes.contains('tabular-nums')).toBe(true);
        expect(classes.contains('text-muted-foreground')).toBe(true);
    });
});

describe('Pagination tombol Sebelumnya/Berikutnya', () => {
    it('halaman pertama: "Sebelumnya" nonaktif, "Berikutnya" tautan apa adanya (query lain ikut dari server)', () => {
        renderPagination();
        const previous = screen.getByText('Sebelumnya').closest('button');
        const next = screen.getByRole('link', { name: 'Berikutnya' });

        expect(previous?.disabled).toBe(true);
        expect(previous?.getAttribute('aria-disabled')).toBe('true');
        expect(next.getAttribute('href')).toBe(
            '/staff/approvals?doctor_id=3&page=2',
        );
    });

    it('halaman terakhir: "Sebelumnya" tautan, "Berikutnya" nonaktif', () => {
        renderPagination({
            meta: { last_page: 2, from: 21, to: 21, total: 21 },
            links: { prev: '/staff/approvals?page=1', next: null },
        });
        const next = screen.getByText('Berikutnya').closest('button');

        expect(
            screen
                .getByRole('link', { name: 'Sebelumnya' })
                .getAttribute('href'),
        ).toBe('/staff/approvals?page=1');
        expect(next?.disabled).toBe(true);
    });

    it('halaman tengah: keduanya tautan, tanpa nomor halaman', () => {
        renderPagination({
            meta: { last_page: 3, from: 21, to: 40, total: 45 },
            links: { prev: '/x?page=1', next: '/x?page=3' },
        });

        expect(
            screen.getAllByRole('link').map((link) => link.textContent),
        ).toEqual(['Sebelumnya', 'Berikutnya']);
    });

    it('menerima objek `pagination` penuh (current_page, per_page) tanpa mengubahnya', () => {
        // Seperti pemakaian nyata: objek dari props halaman, bukan literal.
        const pagination = {
            current_page: 1,
            last_page: 2,
            per_page: 20,
            total: 32,
            from: 1,
            to: 20,
        };
        renderPagination({ meta: pagination });

        expect(screen.getByText('1–20 dari 32')).toBeTruthy();
    });

    it('target sentuh: kedua tombol memakai Button kit (tinggi 44px di ponsel)', () => {
        renderPagination();
        const buttons = [
            screen.getByText('Sebelumnya').closest('[data-slot="button"]'),
            screen.getByRole('link', { name: 'Berikutnya' }),
        ];

        for (const button of buttons) {
            expect(button?.getAttribute('data-slot')).toBe('button');
            expect(button?.classList.contains('h-11')).toBe(true);
        }
    });

    it('atribut pemanggil (data-test) diteruskan ke nav', () => {
        const { container } = renderPagination({
            'data-test': 'approval-pagination',
        } as Partial<Parameters<typeof Pagination>[0]>);

        expect(
            container.querySelector('[data-test="approval-pagination"]')
                ?.tagName,
        ).toBe('NAV');
    });
});

// design/07 §5 (2.4.7): "tidak ada `outline: none` tanpa pengganti" — elemen ber-`outline-none` wajib punya outline fokus.
function outlineRemovedWithoutReplacement(elements: Element[]): Element[] {
    return elements.filter(
        (element) =>
            element.classList.contains('outline-none') &&
            !element.classList.contains('focus-visible:outline-ring'),
    );
}

describe('Pagination token dan fokus (06-code-style C6, design/07 §5)', () => {
    it('tanpa warna mentah atau hex', () => {
        const { container } = renderPagination();
        const tokens = [
            container.firstElementChild as Element,
            ...Array.from(container.querySelectorAll('*')),
        ].flatMap((element) => Array.from(element.classList));
        const rawColor =
            /(^|:)(text|bg|border|ring|outline)-(white|black|(slate|gray|zinc|neutral|red|green|blue|pink)-\d+)/;

        expect(
            tokens.filter(
                (token) =>
                    rawColor.test(token) ||
                    /#[0-9a-fA-F]{3,8}/.test(token),
            ),
        ).toEqual([]);
    });

    it('fokus keyboard terlihat: tidak ada outline yang dihilangkan tanpa pengganti', () => {
        const { container } = renderPagination();
        const elements = Array.from(container.querySelectorAll('*'));

        expect(outlineRemovedWithoutReplacement(elements)).toEqual([]);
    });
});
