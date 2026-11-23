import { cleanup, fireEvent, render, screen } from '@testing-library/react';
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
// jawaban orchestrator Q3 (state dari URL) dan Q8 (kunci halaman beberapa daftar tidak saling mereset).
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
