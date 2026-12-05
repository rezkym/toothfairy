import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';

afterEach(() => {
    cleanup();
});

// Harapan: D-294 (4) dan design/04 §7.4: `ui/pagination` hadir lagi sebagai primitif shadcn (teks Indonesia;
// `PaginationLink` berupa `<button type="button">`, bukan tautan; halaman diganti lewat TanStack Table, bukan `href`);
// tipe `PaginationMeta`/`PaginationLinks` tetap di `components/paginated.ts`. Menggantikan harapan lama komponen tautan
// server (props `meta`/`links`/`label`, rentang "1–20 dari 21", hanya tampil bila > 1 halaman; design/04 §7.1 lama, D-255).
// Perilaku yang masih berlaku dipertahankan: nav berlabel, target sentuh 44px di ponsel, nonaktif bila tidak berlaku,
// tanpa warna mentah, fokus terlihat (design/07 §5). Baris bawah Data Table (rentang, "Baris per halaman", «‹›»,
// tampil-selalu) diuji di `data-table-pagination` (D-290, D-304); primitif ini tidak berubah.
function renderPagination(
    props: { onPrevious?: () => void; onNext?: () => void } = {},
) {
    return render(
        <Pagination aria-label="Halaman daftar persetujuan">
            <PaginationContent>
                <PaginationItem>
                    <PaginationPrevious
                        disabled
                        onClick={props.onPrevious}
                    />
                </PaginationItem>
                <PaginationItem>
                    <PaginationLink isActive>1</PaginationLink>
                </PaginationItem>
                <PaginationItem>
                    <PaginationLink>2</PaginationLink>
                </PaginationItem>
                <PaginationItem>
                    <PaginationEllipsis />
                </PaginationItem>
                <PaginationItem>
                    <PaginationNext onClick={props.onNext} />
                </PaginationItem>
            </PaginationContent>
        </Pagination>,
    );
}

describe('Pagination primitif (design/04 §7.4, D-294 (4))', () => {
    it('D-294: nav berlabel dari aria-label berisi daftar (ul/li); atribut pemanggil (data-test) diteruskan ke nav', () => {
        const { container } = render(
            <Pagination
                aria-label="Halaman daftar persetujuan"
                data-test="approval-pagination"
            >
                <PaginationContent>
                    <PaginationItem>
                        <PaginationLink>1</PaginationLink>
                    </PaginationItem>
                </PaginationContent>
            </Pagination>,
        );
        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar persetujuan',
        });

        expect(nav.getAttribute('data-slot')).toBe('pagination');
        expect(nav.getAttribute('data-test')).toBe('approval-pagination');
        expect(container.querySelector('nav > ul > li')).not.toBeNull();
        expect(screen.getAllByRole('listitem')).toHaveLength(1);
    });

    it('D-294: PaginationLink berupa <button type="button">, bukan tautan; tidak ada role link di paginasi', () => {
        renderPagination();

        const link = screen.getByRole('button', { name: '2' });
        expect(link.tagName).toBe('BUTTON');
        expect(link.getAttribute('type')).toBe('button');
        expect(link.getAttribute('data-slot')).toBe('pagination-link');
        expect(link.hasAttribute('href')).toBe(false);
        expect(screen.queryAllByRole('link')).toHaveLength(0);
    });

    it('D-294: halaman aktif ber-aria-current="page" dan tombol outline; lainnya tanpa aria-current dan ghost', () => {
        renderPagination();

        const active = screen.getByRole('button', { name: '1' });
        const other = screen.getByRole('button', { name: '2' });

        expect(active.getAttribute('aria-current')).toBe('page');
        expect(active.classList.contains('border-input')).toBe(true);
        expect(other.getAttribute('aria-current')).toBeNull();
        expect(other.classList.contains('border-input')).toBe(false);
        expect(other.classList.contains('hover:bg-accent')).toBe(true);
    });

    // D-404: jenis tombol halaman terbaca dari `data-variant` (aktif = outline, lainnya = ghost), bukan dari kelas warna.
    it('D-404: halaman aktif data-variant="outline"; lainnya data-variant="ghost"', () => {
        renderPagination();

        expect(
            screen.getByRole('button', { name: '1' }).dataset.variant,
        ).toBe('outline');
        expect(
            screen.getByRole('button', { name: '2' }).dataset.variant,
        ).toBe('ghost');
    });

    it('D-294: PaginationPrevious/PaginationNext berlabel "Ke halaman sebelumnya"/"Ke halaman berikutnya" dengan teks Indonesia "Sebelumnya"/"Berikutnya" (disembunyikan di bawah 640px)', () => {
        renderPagination();

        const previous = screen.getByRole('button', {
            name: 'Ke halaman sebelumnya',
        });
        const next = screen.getByRole('button', {
            name: 'Ke halaman berikutnya',
        });

        expect(previous.textContent).toBe('Sebelumnya');
        expect(next.textContent).toBe('Berikutnya');
        for (const text of [
            previous.querySelector('span'),
            next.querySelector('span'),
        ]) {
            expect(text?.classList.contains('hidden')).toBe(true);
            expect(text?.classList.contains('sm:block')).toBe(true);
        }
        // Ikon dekoratif: tidak dibacakan.
        expect(previous.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
    });

    it('D-294: tombol nonaktif tidak memanggil onClick; tombol aktif memanggil onClick', () => {
        const onPrevious = vi.fn();
        const onNext = vi.fn();
        renderPagination({ onPrevious, onNext });

        const previous = screen.getByRole('button', {
            name: 'Ke halaman sebelumnya',
        }) as HTMLButtonElement;
        expect(previous.disabled).toBe(true);
        fireEvent.click(previous);
        expect(onPrevious).not.toHaveBeenCalled();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );
        expect(onNext).toHaveBeenCalledTimes(1);
    });

    it('D-294: PaginationEllipsis berteks sr-only "Halaman lainnya" dengan ikon dekoratif', () => {
        const { container } = renderPagination();
        const ellipsis = container.querySelector(
            '[data-slot="pagination-ellipsis"]',
        );

        expect(ellipsis?.querySelector('.sr-only')?.textContent).toBe(
            'Halaman lainnya',
        );
        expect(ellipsis?.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
    });

    it('target sentuh (design/07 §5): tombol nomor 44px di ponsel dan 40px mulai 768px; sebelumnya/berikutnya min lebar 44/40px, tinggi 44/40px', () => {
        renderPagination();

        const number = screen.getByRole('button', { name: '2' });
        expect(number.classList.contains('size-11')).toBe(true);
        expect(number.classList.contains('md:size-10')).toBe(true);

        for (const name of ['Ke halaman sebelumnya', 'Ke halaman berikutnya']) {
            const button = screen.getByRole('button', { name });

            expect(button.classList.contains('h-11')).toBe(true);
            expect(button.classList.contains('md:h-10')).toBe(true);
            expect(button.classList.contains('min-w-11')).toBe(true);
            expect(button.classList.contains('md:min-w-10')).toBe(true);
        }
    });

    it('angka halaman memakai tabular-nums', () => {
        renderPagination();

        expect(
            screen
                .getByRole('button', { name: '1' })
                .classList.contains('tabular-nums'),
        ).toBe(true);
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
                    rawColor.test(token) || /#[0-9a-fA-F]{3,8}/.test(token),
            ),
        ).toEqual([]);
    });

    it('fokus keyboard terlihat: tidak ada outline yang dihilangkan tanpa pengganti', () => {
        const { container } = renderPagination();
        const elements = Array.from(container.querySelectorAll('*'));

        expect(outlineRemovedWithoutReplacement(elements)).toEqual([]);
    });
});
