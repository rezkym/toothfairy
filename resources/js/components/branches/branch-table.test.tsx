import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import { BranchTable } from '@/components/branches/branch-table';
import type { Branch } from '@/components/branches/branch-sheet';
import { singlePage } from '@/components/paginated';
import { expectEmptyTable } from '@/test-support/ui/empty-table-expectation';

// D-285/D-289: Data Table lewat `AdminListSection` membaca `usePage()` (`url`, `errors`) dan memakai `router.get`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/branches',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
beforeAll(() => {
    stubMatchMedia();
});

// Harapan: domains/02-access-organization/ui.md §2.1 baris `admin/branches` (tabel nama, alamat, zona waktu, status; satu menu titik tiga per baris;
// ponsel = daftar dua baris), D-77, D-255 (Table bersama; alamat panjang = "Tampilkan selengkapnya"), design/04-components/03-tables-lists.md §Tabel dan bingkai gulir.
// D-285: props `branches: Paginated` + `q` (kalimat kosong D-77 milik `AdminListSection`, bukan prop `emptyState`).
beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

function row(id: number): HTMLElement {
    const element = document.querySelector<HTMLElement>(
        `[data-test="branch-${id}"]`,
    );

    if (element === null) {
        throw new Error(`baris ${id} tidak ditemukan`);
    }

    return element;
}

function branch(overrides: Partial<Branch> = {}): Branch {
    return {
        id: 4,
        name: 'Cabang Melati',
        address: 'Jl. Melati No. 9',
        contact_phone: null,
        timezone: 'Asia/Jakarta',
        is_active: true,
        can_manage_opening_hours: false,
        ...overrides,
    };
}

describe('BranchTable (D-255)', () => {
    it('memakai ui/table; kepala Nama, Alamat, Zona waktu, Status, dan "Aksi" hanya untuk pembaca layar', () => {
        render(
            <BranchTable
                q={null}
                branches={singlePage([branch()])}
                onEdit={vi.fn()}
                onOpeningHours={vi.fn()}
            />,
        );

        const table = screen.getByRole('table');
        const heads = within(table)
            .getAllByRole('columnheader')
            .map((head) => [
                head.textContent,
                head.querySelector('.sr-only') !== null,
            ]);

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(heads).toEqual([
            ['Nama', false],
            ['Alamat', false],
            ['Zona waktu', false],
            ['Status', false],
            ['Aksi', true],
        ]);
    });

    it('baris: nama, alamat, zona waktu, badge Aktif/Nonaktif; alamat kosong = "—"', () => {
        render(
            <BranchTable
                q={null}
                branches={singlePage([
                    branch(),
                    branch({
                        id: 5,
                        name: 'Cabang Mawar',
                        address: null,
                        is_active: false,
                    }),
                ])}
                onEdit={vi.fn()}
                onOpeningHours={vi.fn()}
            />,
        );

        const first = row(4);
        const second = row(5);

        expect(first.textContent).toContain('Jl. Melati No. 9');
        expect(first.textContent).toContain('Asia/Jakarta');
        expect(first.textContent).toContain('Aktif');
        expect(second.textContent).toContain('—');
        expect(second.textContent).toContain('Nonaktif');
    });

    it('satu menu titik tiga "Menu {nama cabang}" per baris; butir "Ubah" memanggil onEdit dengan id', () => {
        const onEdit = vi.fn();

        render(
            <BranchTable
                q={null}
                branches={singlePage([branch()])}
                onEdit={onEdit}
                onOpeningHours={vi.fn()}
            />,
        );

        expect(row(4).querySelectorAll('button').length).toBe(1);
        expect(
            screen.queryByRole('button', { name: 'Ubah Cabang Melati' }),
        ).toBeNull();

        fireEvent.keyDown(
            screen.getByRole('button', { name: 'Menu Cabang Melati' }),
            { key: 'Enter' },
        );
        fireEvent.click(screen.getByRole('menuitem', { name: 'Ubah' }));

        expect(onEdit).toHaveBeenCalledWith(4);
    });
});

describe('BranchTable kosong tetap berbentuk tabel (D-273)', () => {
    it('judul lima kolom tetap ada dan satu baris isi memuat pesan halaman', () => {
        render(
            <BranchTable
                q={null}
                branches={singlePage([])}
                onEdit={vi.fn()}
                onOpeningHours={vi.fn()}
            />,
        );

        expectEmptyTable(
            screen.getByRole('table'),
            5,
            'branch-empty',
            'Belum ada cabang. Tambah cabang untuk mulai mengatur dokter dan jadwal.',
        );
    });
});
