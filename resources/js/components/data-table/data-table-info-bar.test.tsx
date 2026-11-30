import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DataTableInfoBar } from '@/components/data-table/data-table-info-bar';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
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
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Pasien',
        enableSorting: true,
    }),
]);

const KEYS = {
    page: 'people_page',
    sort: 'people_sort',
    direction: 'people_direction',
    perPage: 'people_per_page',
};

const PAGE_ONE: PaginationMeta = {
    current_page: 1,
    last_page: 5,
    per_page: 10,
    from: 1,
    to: 10,
    total: 46,
};

function Harness({
    paginationMeta = PAGE_ONE,
    withPaginator = true,
    keys,
    summary,
    showSortSelect,
}: {
    paginationMeta?: PaginationMeta;
    withPaginator?: boolean;
    keys?: typeof KEYS;
    summary?: string;
    showSortSelect?: boolean;
}) {
    const table = useDataTable({
        columns,
        rows: [{ id: 1, name: 'Siti Aminah' }],
        paginator: withPaginator
            ? { meta: paginationMeta, links: { prev: null, next: null } }
            : undefined,
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        keys,
        selectable: false,
    });

    return (
        <DataTableInfoBar
            table={table}
            summary={summary}
            showSortSelect={showSortSelect}
            data-test="people-info"
        />
    );
}

function renderAt(url: string, props: Parameters<typeof Harness>[0] = {}) {
    pageState.url = url;

    return render(<Harness {...props} />);
}

function range(): HTMLElement {
    return document.querySelector<HTMLElement>(
        '[data-test="people-info"] [data-slot="pagination-range"]',
    )!;
}

beforeEach(() => {
    get.mockReset();
});

afterEach(() => {
    cleanup();
});

// Harapan: D-291 (3), design/04 §7.4 "Bar info" dan design/07 §2b: kanan "1–10 dari N" + "Baris per halaman" (10, 20, 25, 30,
// 40, 50); kiri ringkasan pilihan dan, di ponsel, "Urutkan menurut". Tanpa paginator tidak dirender.
describe('DataTableInfoBar (D-291 (3), D-294)', () => {
    it('rentang "1–10 dari 46" tanpa kata benda di [data-test="{tabel}-info"] [data-slot="pagination-range"]', () => {
        renderAt('/staff/people', {});

        expect(range().textContent).toBe('1–10 dari 46');
    });

    it('halaman tengah memakai from/to dari server: "21–30 dari 46"', () => {
        renderAt('/staff/people?page=3', {
            paginationMeta: {
                ...PAGE_ONE,
                current_page: 3,
                from: 21,
                to: 30,
            },
        });

        expect(range().textContent).toBe('21–30 dari 46');
    });

    it('halaman kosong atau di luar batas (from/to null): "0 dari 46"', () => {
        renderAt('/staff/people?page=99', {
            paginationMeta: {
                ...PAGE_ONE,
                current_page: 99,
                from: null,
                to: null,
            },
        });

        expect(range().textContent).toBe('0 dari 46');
    });

    it('label "Baris per halaman" terhubung ke pilihan yang menampilkan jumlah baris yang berlaku', () => {
        renderAt('/staff/people?per_page=25', {
            paginationMeta: { ...PAGE_ONE, per_page: 25, to: 25 },
        });

        const select = screen.getByLabelText('Baris per halaman');

        expect(select.getAttribute('role')).toBe('combobox');
        expect(select.textContent).toBe('25');
    });

    it('daftar pilihan persis 10, 20, 25, 30, 40, 50', () => {
        renderAt('/staff/people', {});

        fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });

        expect(
            screen.getAllByRole('option').map((option) => option.textContent),
        ).toEqual(['10', '20', '25', '30', '40', '50']);
    });

    it('memilih jumlah baris mengirim per_page dan kembali ke halaman 1 (kunci lain terbawa)', () => {
        renderAt('/staff/people?q=siti&page=3', {
            paginationMeta: { ...PAGE_ONE, current_page: 3 },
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
            paginationMeta: { ...PAGE_ONE, per_page: 20, current_page: 2 },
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
        renderAt('/staff/people?people_page=2&other_per_page=40', {
            keys: KEYS,
            paginationMeta: { ...PAGE_ONE, current_page: 2 },
        });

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

    it('ringkasan pilihan tampil di kiri bar (prop summary)', () => {
        renderAt('/staff/people', { summary: '2 dari 10 baris dipilih' });

        expect(
            screen
                .getByText('2 dari 10 baris dipilih')
                .closest('[data-test]')
                ?.getAttribute('data-test'),
        ).toBe('people-info');
    });

    it('"Urutkan menurut" ada di kiri (untuk ponsel) dan dapat dimatikan dengan showSortSelect={false}', () => {
        const { unmount } = renderAt('/staff/people', {});

        expect(
            screen.getByRole('combobox', { name: 'Urutkan menurut' }),
        ).toBeTruthy();

        unmount();
        renderAt('/staff/people', { showSortSelect: false });

        expect(
            screen.queryByRole('combobox', { name: 'Urutkan menurut' }),
        ).toBeNull();
    });

    it('tanpa paginator tidak dirender sama sekali', () => {
        renderAt('/staff/people', { withPaginator: false });

        expect(document.querySelector('[data-test="people-info"]')).toBeNull();
        expect(screen.queryByText('Baris per halaman')).toBeNull();
    });
});
