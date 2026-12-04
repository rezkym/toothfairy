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
import * as perPageModule from '@/components/data-table/data-table-per-page';
import { DataTablePerPage } from '@/components/data-table/data-table-per-page';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { PaginationMeta } from '@/components/paginated';
import { TableLayoutProvider } from '@/components/ui/table-layout';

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

const PAGE_ONE: PaginationMeta = {
    current_page: 1,
    last_page: 5,
    per_page: 10,
    from: 1,
    to: 10,
    total: 46,
};

function Harness({
    paginationMeta,
    keys,
    withPaginator = true,
    layout = 'viewport',
}: {
    paginationMeta: PaginationMeta;
    keys?: typeof KEYS;
    withPaginator?: boolean;
    layout?: 'viewport' | 'container';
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
        <TableLayoutProvider value={layout}>
            <DataTablePerPage table={table} />
        </TableLayoutProvider>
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

function pick(option: string): void {
    fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
        key: 'Enter',
    });
    fireEvent.keyDown(screen.getByRole('option', { name: option }), {
        key: 'Enter',
    });
}

beforeEach(() => {
    get.mockReset();
});

afterEach(() => {
    cleanup();
});

// Harapan: D-331 (keputusan user 2 Des 2026): "Baris per halaman" pindah dari baris bawah ke baris atas tabel; perilaku
// tidak berubah dari D-286 (2) dan D-304: label terhubung ke pilihan, 10/20/25/30/40/50, mengganti jumlah baris kembali ke
// halaman 1, `per_page` bawaan tidak ditulis ke URL, kunci per daftar di halaman multi-daftar.
describe('DataTablePerPage (D-331, D-286, D-304)', () => {
    it('label "Baris per halaman" terhubung ke pilihan yang menampilkan jumlah baris yang berlaku', () => {
        renderAt('/staff/people?per_page=25', {
            ...PAGE_ONE,
            per_page: 25,
            to: 25,
        });

        const select = screen.getByLabelText('Baris per halaman');

        expect(select.getAttribute('role')).toBe('combobox');
        expect(select.textContent).toBe('25');
    });

    it('daftar pilihan persis 10, 20, 25, 30, 40, 50 (PAGE_SIZE_OPTIONS diekspor modul ini)', () => {
        renderAt('/staff/people', PAGE_ONE);

        expect([...perPageModule.PAGE_SIZE_OPTIONS]).toEqual([
            10, 20, 25, 30, 40, 50,
        ]);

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

        pick('25');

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

        pick('10');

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

        pick('50');

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { other_per_page: '40', people_per_page: '50' },
            expect.anything(),
        );
    });

    it('tanpa paginator tidak dirender sama sekali', () => {
        pageState.url = '/staff/people';
        render(<Harness paginationMeta={PAGE_ONE} withPaginator={false} />);

        expect(screen.queryByText('Baris per halaman')).toBeNull();
        expect(screen.queryByRole('combobox')).toBeNull();
    });

    it('pemilih setinggi kontrol bawaan (44px ponsel, 40px mulai 768px) dan teks 16px di ponsel', () => {
        renderAt('/staff/people', PAGE_ONE);

        const select = screen.getByLabelText('Baris per halaman');

        expect(select.getAttribute('data-slot')).toBe('select-trigger');
        expect(select.className).toContain('text-base');
        expect(select.className).toContain('md:text-sm');
    });

    it('ponsel: label di atas pemilih (grid, seperti "Urutkan menurut"); mulai 768px sebaris di kiri pemilih', () => {
        renderAt('/staff/people', PAGE_ONE);

        const wrapper = screen
            .getByLabelText('Baris per halaman')
            .closest('[data-slot="data-table-per-page"]');

        expect(wrapper?.className).toContain('grid');
        expect(wrapper?.className).toContain('md:flex');
        expect(wrapper?.className).toContain('md:items-center');
        expect(wrapper?.className).not.toContain('@table:flex');
    });

    it('layout container (D-330): sebaris di kiri pemilih hanya mulai lebar kolom 35rem (@table:), bukan layar 768px', () => {
        pageState.url = '/staff/people';
        render(<Harness paginationMeta={PAGE_ONE} layout="container" />);

        const wrapper = screen
            .getByLabelText('Baris per halaman')
            .closest('[data-slot="data-table-per-page"]');

        expect(wrapper?.className).toContain('grid');
        expect(wrapper?.className).toContain('@table:flex');
        expect(wrapper?.className).not.toContain('md:flex');
    });

    it('D-392 (S6): wadah rata kanan baris kontrol di ponsel walau sendirian (ml-auto), kembali ke kiri mulai 768px (md:ml-0); container memakai @table:ml-0', () => {
        renderAt('/staff/people', PAGE_ONE);
        const viewportWrapper = screen
            .getByLabelText('Baris per halaman')
            .closest('[data-slot="data-table-per-page"]');

        expect(viewportWrapper?.classList.contains('ml-auto')).toBe(true);
        expect(viewportWrapper?.classList.contains('md:ml-0')).toBe(true);
        expect(viewportWrapper?.classList.contains('@table:ml-0')).toBe(false);
        cleanup();

        pageState.url = '/staff/people';
        render(<Harness paginationMeta={PAGE_ONE} layout="container" />);
        const containerWrapper = screen
            .getByLabelText('Baris per halaman')
            .closest('[data-slot="data-table-per-page"]');

        expect(containerWrapper?.classList.contains('ml-auto')).toBe(true);
        expect(containerWrapper?.classList.contains('@table:ml-0')).toBe(true);
        expect(containerWrapper?.classList.contains('md:ml-0')).toBe(false);
    });

    it('D-331 (R4): pemilih selebar kotak labelnya di bawah ambang (rata kanan bingkai), w-20 setelah ambang; container memakai @table:w-20', () => {
        renderAt('/staff/people', PAGE_ONE);
        const viewportSelect = screen.getByLabelText('Baris per halaman');

        expect(viewportSelect.className).toContain('w-full');
        expect(viewportSelect.className).toContain('md:w-20');
        cleanup();

        pageState.url = '/staff/people';
        render(<Harness paginationMeta={PAGE_ONE} layout="container" />);
        const containerSelect = screen.getByLabelText('Baris per halaman');

        expect(containerSelect.className).toContain('w-full');
        expect(containerSelect.className).toContain('@table:w-20');
        expect(containerSelect.className).not.toContain('md:w-20');
    });
});
