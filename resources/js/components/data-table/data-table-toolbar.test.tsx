import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import { useDataTable } from '@/components/data-table/use-data-table';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/people' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
}));

const SEARCH = {
    id: 'people-search',
    label: 'Cari pasien',
    placeholder: 'Nama atau nomor HP',
};

function renderAt(url: string, pageKeys: string[] = ['page'], error?: string) {
    pageState.url = url;

    return render(
        <DataTableToolbar
            url="/staff/people"
            search={{ ...SEARCH, error }}
            pageKeys={pageKeys}
        />,
    );
}

beforeEach(() => {
    get.mockReset();
});

afterEach(() => {
    cleanup();
});

// Harapan: D-265 butir "kotak cari" (memakai SearchField yang ada, parameter `q` tetap), D-255 (kata kosong menghapus q),
// jawaban orchestrator Q3 (state dari URL) dan Q8 (kunci halaman beberapa daftar tidak saling mereset). Pemeriksaan di atas
// memakai Enter (submit langsung, D-287); bagian "D-291" di bawah menambah bar atas: slot `filters`, "Reset", dan urutan DOM.
describe('DataTableToolbar', () => {
    it('memakai SearchField: form role="search" berlabel, nilai awal q dari URL', () => {
        renderAt('/staff/people?q=siti');

        expect(screen.getByRole('search')).toBeTruthy();
        expect(
            (screen.getByLabelText('Cari pasien') as HTMLInputElement).value,
        ).toBe('siti');
    });

    it('mengirim q baru dengan urut dan filter lain terbawa, page kembali ke 1', () => {
        renderAt(
            '/staff/people?date=2026-11-20&sort=name&direction=asc&page=4&q=lama',
        );

        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: ' budi ' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { date: '2026-11-20', sort: 'name', direction: 'asc', q: 'budi' },
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('kata kosong menghapus q', () => {
        renderAt('/staff/people?q=lama&sort=name&direction=asc');

        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: '  ' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { sort: 'name', direction: 'asc' },
            expect.anything(),
        );
    });

    it('halaman multi-daftar: semua kunci halaman yang disebut dibuang, kunci urut semua daftar terbawa', () => {
        renderAt(
            '/staff/people?assistants_page=2&invites_page=3&assistants_sort=name&invites_sort=status&invites_direction=desc',
            ['assistants_page', 'invites_page'],
        );

        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: 'a' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {
                assistants_sort: 'name',
                invites_sort: 'status',
                invites_direction: 'desc',
                q: 'a',
            },
            expect.anything(),
        );
    });

    it('galat validasi q dari server tampil lewat SearchField', () => {
        renderAt('/staff/people', ['page'], 'Ketik minimal 2 huruf.');

        expect(screen.getByText('Ketik minimal 2 huruf.')).toBeTruthy();
        expect(
            screen.getByLabelText('Cari pasien').getAttribute('aria-invalid'),
        ).toBe('true');
    });
});

// D-291 (1)(4)(5): satu bar atas berisi kolom cari berikon, slot filter halaman, lalu "Reset" (tampil hanya bila kunci cari
// atau salah satu `filterKeys` ada di URL); "Reset" membuang kata cari, `filterKeys`, dan kunci halaman semua daftar,
// mempertahankan urut dan `per_page`, `replace: true`, lalu fokus ke kolom cari. Tanpa `search` bar hanya memuat filter.
describe('DataTableToolbar bar atas (D-291)', () => {
    function renderBar(
        url: string,
        props: Partial<Parameters<typeof DataTableToolbar>[0]> = {},
    ) {
        pageState.url = url;

        return render(
            <DataTableToolbar
                url="/staff/people"
                search={SEARCH}
                filterKeys={['role', 'branch_id']}
                filters={<button type="button">Filter contoh</button>}
                {...props}
            />,
        );
    }

    it('urutan DOM = urutan tampilan (D-331): filter halaman, "Reset", lalu kolom cari; data-test bawaan dan Reset', () => {
        renderBar('/staff/people?role=doctor');

        const search = screen.getByRole('search');
        const filter = screen.getByRole('button', { name: 'Filter contoh' });
        const reset = screen.getByRole('button', { name: 'Reset' });

        expect(
            filter.compareDocumentPosition(reset) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            reset.compareDocumentPosition(search) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(reset.getAttribute('data-test')).toBe(
            'data-table-toolbar-reset',
        );
        expect(
            document.querySelector('[data-test="data-table-toolbar"]'),
        ).not.toBeNull();
    });

    it('"Reset" tampil hanya bila kata cari atau salah satu filterKeys ada di URL', () => {
        renderBar('/staff/people');
        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();
        cleanup();

        renderBar('/staff/people?sort=name&per_page=25');
        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();
        cleanup();

        renderBar('/staff/people?q=siti');
        expect(screen.getByRole('button', { name: 'Reset' })).not.toBeNull();
        cleanup();

        renderBar('/staff/people?branch_id=2');
        expect(screen.getByRole('button', { name: 'Reset' })).not.toBeNull();
    });

    it('"Reset" membuang q, filterKeys, dan kunci halaman semua daftar; urut dan per_page terbawa; replace; lalu fokus ke kolom cari', () => {
        renderBar(
            '/staff/people?q=siti&role=doctor&assistants_page=2&invites_page=3&sort=name&direction=desc&per_page=25',
            { pageKeys: ['assistants_page', 'invites_page'] },
        );

        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/people');
        expect(get.mock.calls[0][1]).toEqual({
            sort: 'name',
            direction: 'desc',
            per_page: '25',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            replace: true,
        });

        act(() => {
            get.mock.calls[0][2].onSuccess();
        });
        expect(document.activeElement).toBe(
            screen.getByLabelText('Cari pasien'),
        );
    });

    it('tanpa `search`: bar hanya memuat filter dan Reset hanya mengikuti filterKeys (Laporan, D-295)', () => {
        renderBar('/staff/people?q=siti', { search: undefined });

        expect(screen.queryByRole('search')).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Filter contoh' }),
        ).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();
        cleanup();

        renderBar('/staff/people?role=doctor', { search: undefined });
        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get.mock.calls[0][1]).toEqual({});
    });

    it('kunci cari lain (`search.name`, audit log: causer) ikut dikenali Reset dan dibuang', () => {
        renderBar('/staff/people?causer=budi&sort=time', {
            search: { ...SEARCH, name: 'causer' },
        });

        expect(
            (screen.getByLabelText('Cari pasien') as HTMLInputElement).value,
        ).toBe('budi');

        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get.mock.calls[0][1]).toEqual({ sort: 'time' });
    });
});

// ---- D-331 (keputusan user 2 Des 2026): bar atas dua baris --------------------------------------------------------------
// Baris 1 = filter halaman + "Reset" (hanya bila halaman punya filter). Baris 2 = "Baris per halaman" di kiri, "Cari" di
// kanan (di baris atas tabel). Tanpa filter, "Reset" di kiri kolom cari. Ponsel (<768px): kolom cari dirender SATU kali di
// baris sendiri sesudah filter dan sebelum "Urutkan menurut | Baris" (urutan DOM = urutan tampilan, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal).
type Person = { id: number; name: string };

const columnHelper = createDataTableColumnHelper<Person>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Pasien',
        enableSorting: true,
    }),
]);

const PAGINATOR = {
    meta: {
        current_page: 1,
        per_page: 10,
        last_page: 3,
        from: 1,
        to: 10,
        total: 25,
    },
    links: { prev: null, next: null },
};

function PersonTable() {
    const table = useDataTable({
        columns,
        rows: [{ id: 1, name: 'Siti Aminah' }],
        paginator: PAGINATOR,
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        selectable: false,
    });

    return (
        <DataTable
            table={table}
            data-test="people-table"
            pagination={{ label: 'Halaman daftar pasien' }}
            emptyState={<p>Belum ada pasien.</p>}
        />
    );
}

const media = vi.hoisted(() => ({
    matches: false,
    listeners: new Set<() => void>(),
}));

function stubViewport(phone: boolean): void {
    media.matches = phone;
    media.listeners.clear();
    vi.stubGlobal('matchMedia', () => ({
        get matches() {
            return media.matches;
        },
        addEventListener: (_: string, callback: () => void) =>
            media.listeners.add(callback),
        removeEventListener: (_: string, callback: () => void) =>
            media.listeners.delete(callback),
    }));
}

function renderWithTable(
    url: string,
    props: Partial<Parameters<typeof DataTableToolbar>[0]> = {},
) {
    pageState.url = url;

    return render(
        <DataTableToolbar
            url="/staff/people"
            search={SEARCH}
            data-test="people-toolbar"
            {...props}
        >
            <PersonTable />
        </DataTableToolbar>,
    );
}

function follows(first: Element, second: Element): boolean {
    return Boolean(
        first.compareDocumentPosition(second) &
        Node.DOCUMENT_POSITION_FOLLOWING,
    );
}

function filterRow(): HTMLElement | null {
    return document.querySelector<HTMLElement>(
        '[data-slot="data-table-filters"]',
    );
}

function topRow(): HTMLElement {
    return document.querySelector<HTMLElement>('[data-slot="data-table-top"]')!;
}

const FILTERS = <button type="button">Filter contoh</button>;

describe('DataTableToolbar dua baris di lebar ≥768px (D-331)', () => {
    beforeEach(() => stubViewport(false));
    afterEach(() => vi.unstubAllGlobals());

    it('dengan filter: baris 1 berisi filter dan "Reset"; urutan DOM filter, Reset, "Baris per halaman", cari, tabel', () => {
        renderWithTable('/staff/people?q=siti', {
            filters: FILTERS,
            filterKeys: ['role'],
        });

        const filter = screen.getByRole('button', { name: 'Filter contoh' });
        const reset = screen.getByRole('button', { name: 'Reset' });
        const perPage = screen.getByLabelText('Baris per halaman');
        const search = screen.getByRole('search');
        const table = screen.getByRole('table');

        expect(filterRow()).not.toBeNull();
        expect(filterRow()!.contains(filter)).toBe(true);
        expect(filterRow()!.contains(reset)).toBe(true);
        expect(follows(filter, reset)).toBe(true);
        expect(follows(reset, perPage)).toBe(true);
        expect(follows(perPage, search)).toBe(true);
        expect(follows(search, table)).toBe(true);
        // "Reset" di baris 1, bukan di kelompok cari.
        expect(topRow().contains(reset)).toBe(false);
    });

    it('kolom cari ada di baris atas tabel (baris 2), setelah "Baris per halaman"; satu instance dengan id tunggal', () => {
        renderWithTable('/staff/people', { filters: FILTERS });

        expect(topRow().contains(screen.getByRole('search'))).toBe(true);
        expect(screen.getAllByRole('search')).toHaveLength(1);
        expect(document.querySelectorAll('#people-search')).toHaveLength(1);
        expect(
            topRow().contains(screen.getByLabelText('Baris per halaman')),
        ).toBe(true);
    });

    it('tanpa filter: baris 1 tidak dirender; "Reset" di kiri kolom cari (urutan Baris per halaman, Reset, cari)', () => {
        renderWithTable('/staff/people?q=siti');

        const reset = screen.getByRole('button', { name: 'Reset' });
        const perPage = screen.getByLabelText('Baris per halaman');
        const search = screen.getByRole('search');

        expect(filterRow()).toBeNull();
        expect(follows(perPage, reset)).toBe(true);
        expect(follows(reset, search)).toBe(true);
        expect(topRow().contains(reset)).toBe(true);
        // data-test toolbar melekat pada kelompok cari bila tanpa filter; "Reset" = {data-test}-reset.
        expect(
            document
                .querySelector('[data-test="people-toolbar"]')
                ?.contains(search),
        ).toBe(true);
        expect(reset.getAttribute('data-test')).toBe('people-toolbar-reset');
    });

    it('tanpa filter dan tanpa cari aktif: tidak ada "Reset"; kelompok cari tetap di baris atas', () => {
        renderWithTable('/staff/people');

        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();
        expect(topRow().contains(screen.getByRole('search'))).toBe(true);
    });

    it('dengan filter: data-test toolbar melekat pada baris filter', () => {
        renderWithTable('/staff/people', { filters: FILTERS });

        expect(
            document
                .querySelector('[data-test="people-toolbar"]')
                ?.contains(
                    screen.getByRole('button', { name: 'Filter contoh' }),
                ),
        ).toBe(true);
        expect(
            document
                .querySelector('[data-test="people-toolbar"]')
                ?.contains(screen.getByRole('search')),
        ).toBe(false);
    });

    it('"Reset" di kelompok cari tetap membuang q dan fokus kembali ke kolom cari', () => {
        renderWithTable('/staff/people?q=siti&sort=name&per_page=25');

        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get.mock.calls[0][1]).toEqual({
            sort: 'name',
            per_page: '25',
        });
        act(() => {
            get.mock.calls[0][2].onSuccess();
        });
        expect(document.activeElement).toBe(
            screen.getByLabelText('Cari pasien'),
        );
    });
});

describe('DataTableToolbar di ponsel <768px (D-331)', () => {
    beforeEach(() => stubViewport(true));
    afterEach(() => vi.unstubAllGlobals());

    it('urutan DOM = urutan tampilan: filter, Reset, kolom cari (baris sendiri), "Urutkan menurut", "Baris per halaman", tabel', () => {
        renderWithTable('/staff/people?q=siti', {
            filters: FILTERS,
            filterKeys: ['role'],
        });

        const filter = screen.getByRole('button', { name: 'Filter contoh' });
        const reset = screen.getByRole('button', { name: 'Reset' });
        const search = screen.getByRole('search');
        const sort = screen.getByRole('combobox', { name: 'Urutkan menurut' });
        const perPage = screen.getByLabelText('Baris per halaman');
        const table = screen.getByRole('table');

        expect(follows(filter, reset)).toBe(true);
        expect(follows(reset, search)).toBe(true);
        expect(follows(search, sort)).toBe(true);
        expect(follows(sort, perPage)).toBe(true);
        expect(follows(perPage, table)).toBe(true);
        // Kolom cari di baris sendiri, bukan di dalam baris atas tabel.
        expect(topRow().contains(search)).toBe(false);
    });

    it('hanya satu instance kolom cari dan satu id', () => {
        renderWithTable('/staff/people', { filters: FILTERS });

        expect(screen.getAllByRole('search')).toHaveLength(1);
        expect(document.querySelectorAll('#people-search')).toHaveLength(1);
    });

    it('tanpa filter: [Reset][kolom cari] satu kelompok sebelum baris atas tabel', () => {
        renderWithTable('/staff/people?q=siti');

        const reset = screen.getByRole('button', { name: 'Reset' });
        const search = screen.getByRole('search');

        expect(filterRow()).toBeNull();
        expect(follows(reset, search)).toBe(true);
        expect(follows(search, topRow())).toBe(true);
        expect(
            reset.parentElement ===
                search.closest('[data-slot="data-table-search"]'),
        ).toBe(true);
    });

    it('melewati 768px: kolom cari pindah tempat tetap satu instance (isian yang sedang diketik hilang, diterima)', () => {
        renderWithTable('/staff/people');
        expect(topRow().contains(screen.getByRole('search'))).toBe(false);

        act(() => {
            media.matches = false;
            media.listeners.forEach((listener) => listener());
        });

        expect(screen.getAllByRole('search')).toHaveLength(1);
        expect(topRow().contains(screen.getByRole('search'))).toBe(true);
    });
});

describe('DataTableToolbar tanpa children (halaman multi-tabel dan Laporan, D-331)', () => {
    it('hanya cari: tanpa baris filter; kelompok cari rata kanan mulai 768px dan selebar layar di ponsel', () => {
        pageState.url = '/staff/people';
        render(<DataTableToolbar url="/staff/people" search={SEARCH} />);

        expect(filterRow()).toBeNull();
        const group = screen
            .getByRole('search')
            .closest('[data-slot="data-table-search"]') as HTMLElement;
        expect(group).not.toBeNull();
        expect(group.parentElement?.className).toContain('md:justify-end');
        expect(group.className).toContain('w-full');
    });

    it('filter + cari: baris 1 = filter dan Reset, baris 2 = cari; tanpa baris atas tabel', () => {
        pageState.url = '/staff/people?role=doctor';
        render(
            <DataTableToolbar
                url="/staff/people"
                search={SEARCH}
                filters={FILTERS}
                filterKeys={['role']}
            />,
        );

        const filter = screen.getByRole('button', { name: 'Filter contoh' });
        const reset = screen.getByRole('button', { name: 'Reset' });
        const search = screen.getByRole('search');

        expect(filterRow()!.contains(reset)).toBe(true);
        expect(follows(reset, search)).toBe(true);
        expect(filterRow()!.contains(filter)).toBe(true);
        expect(filterRow()!.contains(search)).toBe(false);
    });

    it('tanpa cari (Laporan): hanya baris filter', () => {
        pageState.url = '/staff/people';
        render(
            <DataTableToolbar
                url="/staff/people"
                filters={FILTERS}
                filterKeys={['role']}
            />,
        );

        expect(filterRow()).not.toBeNull();
        expect(screen.queryByRole('search')).toBeNull();
        expect(
            document.querySelector('[data-slot="data-table-search"]'),
        ).toBeNull();
    });
});
