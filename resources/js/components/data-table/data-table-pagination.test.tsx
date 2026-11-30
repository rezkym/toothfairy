import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import * as paginationModule from '@/components/data-table/data-table-pagination';
import { DataTablePagination } from '@/components/data-table/data-table-pagination';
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

function NoPaginatorHarness() {
    const table = useDataTable({
        columns,
        rows: [{ id: 1, name: 'Siti Aminah' }],
        getRowId: (person) => String(person.id),
        url: '/staff/people',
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

const PAGE_ONE: PaginationMeta = {
    current_page: 1,
    last_page: 5,
    per_page: 10,
    from: 1,
    to: 10,
    total: 46,
};

function range(): HTMLElement {
    return document.querySelector<HTMLElement>(
        '[data-test="people-pagination"] [data-slot="pagination-range"]',
    )!;
}

function nav(): HTMLElement {
    return screen.getByRole('navigation', { name: 'Halaman daftar pasien' });
}

// Harapan: D-304 (1) dan design/04 §7.4 (pola bawaan Data Table shadcn): wadah di bawah tabel ber-`data-test`; kiri rentang
// "1–10 dari 46"; kanan "Baris per halaman [10]", "Halaman 2 dari 5", dan empat tombol ikon. Tanpa nomor halaman, tanpa
// elipsis, tanpa tulisan "Sebelumnya"/"Berikutnya".
describe('DataTablePagination bentuk bawaan shadcn (D-304)', () => {
    it('wadah ber-data-test memuat rentang di kiri, "Baris per halaman", lalu nav paginasi (urutan DOM = urutan Tab)', () => {
        renderAt('/staff/people', PAGE_ONE);

        const container = document.querySelector<HTMLElement>(
            '[data-test="people-pagination"]',
        )!;
        const rowsPerPage = screen.getByLabelText('Baris per halaman');

        expect(container.tagName).toBe('DIV');
        expect(container.contains(range())).toBe(true);
        expect(container.contains(rowsPerPage)).toBe(true);
        expect(container.contains(nav())).toBe(true);
        expect(
            range().compareDocumentPosition(rowsPerPage) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            rowsPerPage.compareDocumentPosition(nav()) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        // Rentang di luar nav: nav hanya berisi "Halaman x dari y" dan tombol.
        expect(nav().contains(range())).toBe(false);
        expect(nav().contains(rowsPerPage)).toBe(false);
    });

    it('rentang "1–10 dari 46" tanpa kata benda di kiri (14px, muted, tabular-nums)', () => {
        renderAt('/staff/people', PAGE_ONE);

        expect(range().textContent).toBe('1–10 dari 46');
        expect(range().className).toContain('text-sm');
        expect(range().className).toContain('text-muted-foreground');
        expect(range().className).toContain('tabular-nums');
    });

    it('halaman tengah memakai from/to dari server: "21–30 dari 46"', () => {
        renderAt('/staff/people?page=3', {
            ...PAGE_ONE,
            current_page: 3,
            from: 21,
            to: 30,
        });

        expect(range().textContent).toBe('21–30 dari 46');
    });

    it('halaman kosong atau di luar batas (from/to null): "0 dari 46"', () => {
        renderAt('/staff/people?page=99', {
            ...PAGE_ONE,
            current_page: 99,
            from: null,
            to: null,
        });

        expect(range().textContent).toBe('0 dari 46');
    });

    it('"Halaman 2 dari 5" di dalam nav (data-slot pagination-page)', () => {
        renderAt('/staff/people?page=2', meta(2, 5));

        const page = nav().querySelector('[data-slot="pagination-page"]')!;

        expect(page.textContent).toBe('Halaman 2 dari 5');
        expect(page.className).toContain('tabular-nums');
    });

    it('nav berlabel berisi tepat empat tombol: pertama, sebelumnya, berikutnya, terakhir (urutan itu)', () => {
        renderAt('/staff/people?page=2', meta(2, 5));

        expect(
            within(nav())
                .getAllByRole('button')
                .map((item) => item.getAttribute('aria-label')),
        ).toEqual([
            'Ke halaman pertama',
            'Ke halaman sebelumnya',
            'Ke halaman berikutnya',
            'Ke halaman terakhir',
        ]);
        for (const item of within(nav()).getAllByRole('button')) {
            expect((item as HTMLButtonElement).type).toBe('button');
            expect(item.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
                'true',
            );
            expect(item.textContent).toBe('');
        }
        expect(nav().querySelector('a')).toBeNull();
    });

    it('tanpa nomor halaman, tanpa elipsis, tanpa tulisan Sebelumnya/Berikutnya, tanpa aria-current', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        for (const page of [1, 4, 5, 6, 12]) {
            expect(
                screen.queryByRole('button', { name: `Ke halaman ${page}` }),
            ).toBeNull();
        }
        expect(screen.queryByText('Halaman lainnya')).toBeNull();
        expect(screen.queryByText('Sebelumnya')).toBeNull();
        expect(screen.queryByText('Berikutnya')).toBeNull();
        expect(document.querySelector('[aria-current]')).toBeNull();
        expect(
            document.querySelector('[data-slot="pagination-link"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-slot="pagination-ellipsis"]'),
        ).toBeNull();
    });

    it('modul tidak lagi mengekspor pageItems; PAGE_SIZE_OPTIONS tetap 10/20/25/30/40/50', () => {
        expect(paginationModule).not.toHaveProperty('pageItems');
        expect([...paginationModule.PAGE_SIZE_OPTIONS]).toEqual([
            10, 20, 25, 30, 40, 50,
        ]);
    });

    it('« dan » hanya mulai 768px (hidden md:inline-flex); ‹ dan › selalu tampil', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        for (const name of ['Ke halaman pertama', 'Ke halaman terakhir']) {
            expect(button(name).className).toContain('hidden');
            expect(button(name).className).toContain('md:inline-flex');
        }
        for (const name of ['Ke halaman sebelumnya', 'Ke halaman berikutnya']) {
            expect(button(name).className).not.toContain('hidden');
        }
    });

    it('tombol 44px di ponsel dan 32px mulai 768px (size-11 md:size-8, sama dengan tombol aksi baris, D-297); bukan 40px', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        for (const item of within(nav()).getAllByRole('button')) {
            expect(item.className).toContain('size-11');
            expect(item.className).toContain('md:size-8');
            expect(item.className).not.toContain('md:size-10');
            expect(item.getAttribute('data-slot')).toBe('button');
            expect(item.className).toContain('border-input');
        }
    });

    it('nav tidak berada di tengah: kelas tengah primitif (mx-auto, justify-center) ditimpa', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        expect(nav().getAttribute('data-slot')).toBe('pagination');
        expect(nav().className).not.toContain('mx-auto');
        expect(nav().className).not.toContain('justify-center');
    });
});

// Harapan: D-286 (2) dan design/04 §7.4 (dipindah dari bar info, D-304): label "Baris per halaman" terhubung ke pilihan;
// 10, 20, 25, 30, 40, 50; mengganti jumlah baris kembali ke halaman 1 dan `per_page` bawaan tidak ditulis ke URL.
describe('DataTablePagination "Baris per halaman" (D-286, D-304)', () => {
    it('label terhubung ke pilihan yang menampilkan jumlah baris yang berlaku', () => {
        renderAt('/staff/people?per_page=25', {
            ...PAGE_ONE,
            per_page: 25,
            to: 25,
        });

        const select = screen.getByLabelText('Baris per halaman');

        expect(select.getAttribute('role')).toBe('combobox');
        expect(select.textContent).toBe('25');
    });

    it('daftar pilihan persis 10, 20, 25, 30, 40, 50', () => {
        renderAt('/staff/people', PAGE_ONE);

        fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });

        expect(
            screen.getAllByRole('option').map((option) => option.textContent),
        ).toEqual(['10', '20', '25', '30', '40', '50']);
    });

    it('memilih jumlah baris mengirim per_page dan kembali ke halaman 1 (kunci lain terbawa)', () => {
        renderAt('/staff/people?q=siti&page=3', {
            ...PAGE_ONE,
            current_page: 3,
        });

        fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: '25' }), {
            key: 'Enter',
        });

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { q: 'siti', per_page: '25' },
            { preserveState: true, preserveScroll: true },
        );
    });

    it('memilih jumlah baris bawaan (10) tidak menulis per_page ke URL', () => {
        renderAt('/staff/people?per_page=20&page=2', {
            ...PAGE_ONE,
            per_page: 20,
            current_page: 2,
        });

        fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: '10' }), {
            key: 'Enter',
        });

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {},
            expect.anything(),
        );
    });

    it('halaman multi-daftar: memakai kunci jumlah baris dan halaman daftar itu sendiri', () => {
        renderAt(
            '/staff/people?people_page=2&other_per_page=40',
            { ...PAGE_ONE, current_page: 2 },
            KEYS,
        );

        fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: '50' }), {
            key: 'Enter',
        });

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { other_per_page: '40', people_per_page: '50' },
            expect.anything(),
        );
    });

    it('tanpa paginator tidak dirender sama sekali', () => {
        pageState.url = '/staff/people';
        render(<NoPaginatorHarness />);

        expect(
            document.querySelector('[data-test="people-pagination"]'),
        ).toBeNull();
        expect(screen.queryByText('Baris per halaman')).toBeNull();
    });
});

// Harapan: D-286 (1) (halaman dikirim lewat query, page=1 tidak ditulis, kunci lain terbawa) dan D-294 (tombol memakai
// fitur paginasi, bukan tautan).
describe('DataTablePagination pindah halaman (D-286, D-294)', () => {
    it.each([
        ['Ke halaman berikutnya', '6'],
        ['Ke halaman sebelumnya', '4'],
        ['Ke halaman terakhir', '12'],
    ])('"%s" mengirim page=%s', (name, page) => {
        renderAt('/staff/people?page=5', meta(5, 12));

        fireEvent.click(button(name));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { page },
            { preserveState: true, preserveScroll: true },
        );
    });

    it('"Ke halaman pertama": halaman 1 tidak ditulis ke URL', () => {
        renderAt('/staff/people?page=5', meta(5, 12));

        fireEvent.click(button('Ke halaman pertama'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {},
            expect.anything(),
        );
    });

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

        expect(nav()).toBeTruthy();
        expect(range().textContent).toBe('0 dari 0');
        expect(screen.getByText('Halaman 1 dari 1')).toBeTruthy();
        expect(screen.getByLabelText('Baris per halaman')).toBeTruthy();
        for (const item of within(nav()).getAllByRole('button')) {
            expect((item as HTMLButtonElement).disabled).toBe(true);
        }
    });

    // Jalan kembali dari halaman di luar batas (D-290 (1), design/04 §7.4): tombol "Ke halaman terakhir" (tanpa nomor halaman, D-304).
    it('halaman di luar batas (?page=99 dari 12): "Ke halaman terakhir" aktif dan mengembalikan ke halaman 12', () => {
        renderAt('/staff/people?page=99', {
            current_page: 99,
            last_page: 12,
            per_page: 10,
            from: null,
            to: null,
            total: 112,
        });

        expect(range().textContent).toBe('0 dari 112');
        expect(button('Ke halaman terakhir').disabled).toBe(false);
        expect(button('Ke halaman berikutnya').disabled).toBe(true);

        fireEvent.click(button('Ke halaman terakhir'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { page: '12' },
            expect.anything(),
        );
    });
});
