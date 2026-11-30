import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import {
    DataTablePagination,
    pageItems,
} from '@/components/data-table/data-table-pagination';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { PaginationMeta } from '@/components/paginated';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/people' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
}));

type Person = { id: number; name: string };

const columnHelper = createDataTableColumnHelper<Person>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', { id: 'name', header: 'Pasien' }),
]);

const KEYS = {
    page: 'people_page',
    sort: 'people_sort',
    direction: 'people_direction',
    perPage: 'people_per_page',
};

function meta(currentPage: number, lastPage: number, perPage = 10) {
    const total = lastPage * perPage - 4;

    return {
        current_page: currentPage,
        last_page: lastPage,
        per_page: perPage,
        from: (currentPage - 1) * perPage + 1,
        to: Math.min(currentPage * perPage, total),
        total,
    } satisfies PaginationMeta;
}

function Harness({
    paginationMeta,
    keys,
}: {
    paginationMeta: PaginationMeta;
    keys?: typeof KEYS;
}) {
    const table = useDataTable({
        columns,
        rows: [{ id: 1, name: 'Siti Aminah' }],
        paginator: {
            meta: paginationMeta,
            links: { prev: null, next: null },
        },
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        keys,
        selectable: false,
    });

    return (
        <DataTablePagination
            table={table}
            label="Halaman daftar pasien"
            data-test="people-pagination"
        />
    );
}

function renderAt(
    url: string,
    paginationMeta: PaginationMeta,
    keys?: typeof KEYS,
) {
    pageState.url = url;

    return render(<Harness paginationMeta={paginationMeta} keys={keys} />);
}

function button(name: string): HTMLButtonElement {
    return screen.getByRole('button', { name }) as HTMLButtonElement;
}

beforeEach(() => {
    get.mockReset();
});

afterEach(() => {
    cleanup();
});

/** Elipsis ditulis "…" supaya harapan tidak bergantung pada nama internal penanda elipsis. */
function shown(current: number, count: number, siblings?: number) {
    return pageItems(current, count, siblings).map((item) =>
        typeof item === 'number' ? item : '…',
    );
}

// Harapan: D-294 (1) dan design/04 §7.4: nomor yang tampil = halaman pertama dan terakhir + satu tetangga halaman aktif;
// celah tepat satu halaman diisi nomornya, celah lebih lebar menjadi elipsis. Contoh dokumen: "1 … 4 [5] 6 … 12".
describe('pageItems (D-294 (1))', () => {
    it.each([
        ['halaman tengah: 5 dari 12', 5, 12, [1, '…', 4, 5, 6, '…', 12]],
        ['halaman pertama: 1 dari 12', 1, 12, [1, 2, '…', 12]],
        ['halaman terakhir: 12 dari 12', 12, 12, [1, '…', 11, 12]],
        [
            'celah tepat satu halaman diisi: 4 dari 7',
            4,
            7,
            [1, 2, 3, 4, 5, 6, 7],
        ],
        ['celah tepat satu di satu sisi: 2 dari 5', 2, 5, [1, 2, 3, 4, 5]],
        ['celah dua halaman jadi elipsis: 5 dari 6', 5, 6, [1, '…', 4, 5, 6]],
        ['satu halaman saja', 1, 1, [1]],
    ])('%s', (_name, current, count, expected) => {
        expect(shown(current, count)).toEqual(expected);
    });

    it('jumlah tetangga dapat diatur: dua tetangga → 1 … 4 5 [6] 7 8 … 12', () => {
        expect(shown(6, 12, 2)).toEqual([1, '…', 4, 5, 6, 7, 8, '…', 12]);
    });
});

// Harapan: D-294 (1) dan design/07 §2b (teks): nav berlabel, tombol "Ke halaman N", halaman aktif `aria-current="page"`,
// elipsis bertulisan `sr-only` "Halaman lainnya".
describe('DataTablePagination bernomor (D-294)', () => {
    it('nav berlabel; nomor "1 … 4 5 6 … 12" ber-aria-label "Ke halaman N"; hanya halaman aktif aria-current="page"', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });
        expect(nav.getAttribute('data-test')).toBe('people-pagination');

        const numbered = [1, 4, 5, 6, 12].map((page) =>
            button(`Ke halaman ${page}`),
        );
        expect(numbered.map((item) => item.textContent)).toEqual([
            '1',
            '4',
            '5',
            '6',
            '12',
        ]);
        expect(
            numbered.map((item) => item.getAttribute('aria-current')),
        ).toEqual([null, null, 'page', null, null]);
        expect(
            screen.queryByRole('button', { name: 'Ke halaman 2' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Ke halaman 11' }),
        ).toBeNull();
    });

    it('elipsis memuat teks sr-only "Halaman lainnya", satu per celah', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        expect(screen.getAllByText('Halaman lainnya')).toHaveLength(2);
        expect(
            screen
                .getAllByText('Halaman lainnya')
                .every((item) => item.className.includes('sr-only')),
        ).toBe(true);
    });

    it('tombol berupa <button type="button"> (bukan tautan) berlabel pertama/sebelumnya/berikutnya/terakhir', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        for (const name of [
            'Ke halaman pertama',
            'Ke halaman sebelumnya',
            'Ke halaman berikutnya',
            'Ke halaman terakhir',
            'Ke halaman 6',
        ]) {
            expect(button(name).type).toBe('button');
        }

        expect(document.querySelector('nav a')).toBeNull();
        expect(screen.getByText('Sebelumnya')).toBeTruthy();
        expect(screen.getByText('Berikutnya')).toBeTruthy();
    });

    it('pola lebar: bawah 640px "Halaman 5 dari 12"; nomor dan teks mulai 640px; « » mulai 768px', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        const wrapper = (element: HTMLElement) => element.closest('li')!;

        expect(
            wrapper(screen.getByText('Halaman 5 dari 12')).className,
        ).toContain('sm:hidden');
        expect(wrapper(button('Ke halaman 6')).className).toContain(
            'hidden sm:block',
        );
        expect(wrapper(button('Ke halaman pertama')).className).toContain(
            'hidden md:block',
        );
        expect(wrapper(button('Ke halaman terakhir')).className).toContain(
            'hidden md:block',
        );
        expect(
            wrapper(button('Ke halaman sebelumnya')).className,
        ).not.toContain('hidden');
        expect(
            wrapper(button('Ke halaman berikutnya')).className,
        ).not.toContain('hidden');
    });

    it('ukuran tombol 44px di ponsel dan 40px mulai 768px (size-11 md:size-10)', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        for (const name of ['Ke halaman 6', 'Ke halaman pertama']) {
            expect(button(name).className).toContain('size-11');
            expect(button(name).className).toContain('md:size-10');
        }
    });
});

// Harapan: D-286 (1) (halaman dikirim lewat query, page=1 tidak ditulis, kunci lain terbawa) dan D-294 (tombol memakai
// fitur paginasi, bukan tautan).
describe('DataTablePagination pindah halaman (D-286, D-294)', () => {
    it.each([
        ['Ke halaman 6', '6'],
        ['Ke halaman berikutnya', '6'],
        ['Ke halaman sebelumnya', '4'],
        ['Ke halaman terakhir', '12'],
        ['Ke halaman 12', '12'],
    ])('"%s" mengirim page=%s', (name, page) => {
        renderAt('/staff/people?page=5', meta(5, 12));

        fireEvent.click(button(name));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { page },
            { preserveState: true, preserveScroll: true },
        );
    });

    it.each(['Ke halaman pertama', 'Ke halaman 1'])(
        '"%s": halaman 1 tidak ditulis ke URL',
        (name) => {
            renderAt('/staff/people?page=5', meta(5, 12));

            fireEvent.click(button(name));

            expect(get).toHaveBeenCalledWith(
                '/staff/people',
                {},
                expect.anything(),
            );
        },
    );

    it('kunci cari, urut, dan jumlah baris terbawa; kunci halaman daftar bernama sendiri dipakai', () => {
        renderAt(
            '/staff/people?q=siti&people_sort=name&people_direction=desc&people_per_page=20&people_page=2&other_page=3',
            meta(2, 12, 20),
            KEYS,
        );

        fireEvent.click(button('Ke halaman berikutnya'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {
                q: 'siti',
                people_sort: 'name',
                people_direction: 'desc',
                other_page: '3',
                people_per_page: '20',
                people_page: '3',
            },
            expect.anything(),
        );
    });
});

// Harapan: D-290 dan design/04 §7.4 "Selalu tampil": paginasi tampil setiap kali tabel punya paginator (satu halaman, nol
// baris, halaman di luar batas); tombol yang tidak berlaku nonaktif.
describe('DataTablePagination selalu tampil (D-290)', () => {
    it('halaman pertama: "pertama" dan "sebelumnya" nonaktif, "berikutnya" dan "terakhir" aktif', () => {
        renderAt('/staff/people', meta(1, 12));

        expect(button('Ke halaman pertama').disabled).toBe(true);
        expect(button('Ke halaman sebelumnya').disabled).toBe(true);
        expect(button('Ke halaman berikutnya').disabled).toBe(false);
        expect(button('Ke halaman terakhir').disabled).toBe(false);
    });

    it('halaman terakhir: "berikutnya" dan "terakhir" nonaktif, "pertama" dan "sebelumnya" aktif', () => {
        renderAt('/staff/people?page=12', meta(12, 12));

        expect(button('Ke halaman berikutnya').disabled).toBe(true);
        expect(button('Ke halaman terakhir').disabled).toBe(true);
        expect(button('Ke halaman pertama').disabled).toBe(false);
        expect(button('Ke halaman sebelumnya').disabled).toBe(false);
    });

    it('satu halaman: tetap tampil, semua tombol navigasi nonaktif, "Halaman 1 dari 1"', () => {
        renderAt('/staff/people', meta(1, 1));

        expect(screen.getByText('Halaman 1 dari 1')).toBeTruthy();
        expect(button('Ke halaman 1').getAttribute('aria-current')).toBe(
            'page',
        );

        for (const name of [
            'Ke halaman pertama',
            'Ke halaman sebelumnya',
            'Ke halaman berikutnya',
            'Ke halaman terakhir',
        ]) {
            expect(button(name).disabled).toBe(true);
        }
    });

    it('nol baris (from/to null, last_page 1): tetap tampil dan nonaktif', () => {
        renderAt('/staff/people', {
            current_page: 1,
            last_page: 1,
            per_page: 10,
            from: null,
            to: null,
            total: 0,
        });

        expect(
            screen.getByRole('navigation', { name: 'Halaman daftar pasien' }),
        ).toBeTruthy();
        expect(button('Ke halaman berikutnya').disabled).toBe(true);
    });

    // Jalan kembali dari halaman di luar batas (D-290 (1), design/04 §7.4): "Ke halaman terakhir" atau nomor halaman terakhir.
    it('halaman di luar batas (?page=99 dari 12): nomor halaman terakhir mengembalikan ke halaman 12', () => {
        renderAt('/staff/people?page=99', {
            current_page: 99,
            last_page: 12,
            per_page: 10,
            from: null,
            to: null,
            total: 112,
        });

        fireEvent.click(button('Ke halaman 12'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { page: '12' },
            expect.anything(),
        );
    });

    it('halaman di luar batas (?page=99 dari 12): "Ke halaman terakhir" aktif dan mengembalikan ke halaman 12', () => {
        renderAt('/staff/people?page=99', {
            current_page: 99,
            last_page: 12,
            per_page: 10,
            from: null,
            to: null,
            total: 112,
        });

        expect(button('Ke halaman terakhir').disabled).toBe(false);

        fireEvent.click(button('Ke halaman terakhir'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { page: '12' },
            expect.anything(),
        );
    });
});
