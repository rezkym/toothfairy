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

import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';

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

    it('urutan DOM = urutan tampilan: kolom cari, filter halaman, lalu "Reset"; data-test bawaan dan Reset', () => {
        renderBar('/staff/people?role=doctor');

        const search = screen.getByRole('search');
        const filter = screen.getByRole('button', { name: 'Filter contoh' });
        const reset = screen.getByRole('button', { name: 'Reset' });

        expect(
            search.compareDocumentPosition(filter) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            filter.compareDocumentPosition(reset) &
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
