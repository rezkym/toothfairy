import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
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
import { useDataTable } from '@/components/data-table/use-data-table';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/people' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

type Person = { id: number; name: string; status: string };

const ROWS: Person[] = [
    { id: 1, name: 'Siti Aminah', status: 'Terdaftar' },
    { id: 2, name: 'Budi Santoso', status: 'Menunggu' },
];

const columnHelper = createDataTableColumnHelper<Person>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Pasien',
        enableSorting: true,
    }),
    columnHelper.accessor('status', {
        id: 'status',
        header: 'Status',
        enableSorting: true,
    }),
]);

function Harness() {
    const table = useDataTable({
        columns,
        rows: ROWS,
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        getRowLabel: (person) => person.name,
    });

    return (
        <DataTable
            table={table}
            data-test="people-table"
            emptyState={<p>Belum ada pasien.</p>}
        />
    );
}

function ariaSort(title: string): string | null {
    return screen
        .getByRole('columnheader', { name: new RegExp(title) })
        .getAttribute('aria-sort');
}

function iconOf(title: string): string {
    const button = screen.getByRole('button', { name: `Urutkan ${title}` });
    const icon = button.querySelector('svg');

    return (
        ['arrow-up', 'arrow-down', 'chevrons-up-down'].find((name) =>
            icon?.classList.contains(`lucide-${name}`),
        ) ?? 'tidak dikenal'
    );
}

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/people';
});

afterEach(() => {
    cleanup();
});

// Harapan: D-265 dan design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal (aria-sort sesuai WCAG 4.1.2): setelah navigasi Inertia di halaman yang sama
// (`preserveState`, komponen tidak dipasang ulang) URL berubah dan judul kolom, ikon, serta pilihan urut ponsel harus
// mengikuti URL itu, bukan hanya saat halaman dimuat ulang. Temuan jalur F, 23 Nov 2026.
describe('urut kolom mengikuti perubahan URL pada komponen yang sama', () => {
    it('aria-sort dan ikon: bawaan → menaik → menurun → bawaan', () => {
        const { rerender } = render(<Harness />);
        expect(ariaSort('Pasien')).toBe('none');
        expect(iconOf('Pasien')).toBe('chevrons-up-down');

        pageState.url = '/staff/people?sort=name&direction=asc';
        rerender(<Harness />);
        expect(ariaSort('Pasien')).toBe('ascending');
        expect(iconOf('Pasien')).toBe('arrow-up');

        pageState.url = '/staff/people?sort=name&direction=desc';
        rerender(<Harness />);
        expect(ariaSort('Pasien')).toBe('descending');
        expect(iconOf('Pasien')).toBe('arrow-down');

        pageState.url = '/staff/people';
        rerender(<Harness />);
        expect(ariaSort('Pasien')).toBe('none');
        expect(iconOf('Pasien')).toBe('chevrons-up-down');
    });

    it('pindah kolom: kolom lama kembali netral, kolom baru terurut', () => {
        pageState.url = '/staff/people?sort=name&direction=asc';
        const { rerender } = render(<Harness />);

        pageState.url = '/staff/people?sort=status&direction=desc';
        rerender(<Harness />);

        expect(ariaSort('Pasien')).toBe('none');
        expect(iconOf('Pasien')).toBe('chevrons-up-down');
        expect(ariaSort('Status')).toBe('descending');
        expect(iconOf('Status')).toBe('arrow-down');
    });

    it('klik berikutnya memakai arah dari URL terbaru (siklus tidak macet)', () => {
        const { rerender } = render(<Harness />);

        pageState.url = '/staff/people?sort=name&direction=asc';
        rerender(<Harness />);
        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));
        expect(get).toHaveBeenLastCalledWith(
            '/staff/people',
            { sort: 'name', direction: 'desc' },
            expect.anything(),
        );

        pageState.url = '/staff/people?sort=name&direction=desc';
        rerender(<Harness />);
        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));
        expect(get).toHaveBeenLastCalledWith(
            '/staff/people',
            {},
            expect.anything(),
        );
    });

    it('pilihan urut ponsel konsisten dengan URL terbaru', () => {
        const { rerender } = render(<Harness />);
        const select = () =>
            screen.getByRole('combobox', { name: 'Urutkan menurut' });
        expect(select().textContent).toContain('Urutan bawaan');

        pageState.url = '/staff/people?sort=status&direction=asc';
        rerender(<Harness />);
        expect(select().textContent).toContain('Status, menaik');

        pageState.url = '/staff/people';
        rerender(<Harness />);
        expect(select().textContent).toContain('Urutan bawaan');
    });
});

describe('pilih baris setelah URL berubah pada komponen yang sama', () => {
    it('baris yang sama dapat dipilih lagi setelah pilihan di-reset oleh perubahan URL', () => {
        const { rerender } = render(<Harness />);
        const checkbox = () =>
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' });

        fireEvent.click(checkbox());
        expect(checkbox().getAttribute('aria-checked')).toBe('true');

        pageState.url = '/staff/people?page=2';
        rerender(<Harness />);
        expect(checkbox().getAttribute('aria-checked')).toBe('false');

        fireEvent.click(checkbox());
        expect(checkbox().getAttribute('aria-checked')).toBe('true');
    });

    it('"pilih semua" bekerja lagi setelah URL berubah', () => {
        const { rerender } = render(<Harness />);
        const all = () =>
            screen.getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            });

        fireEvent.click(all());
        pageState.url = '/staff/people?sort=name&direction=asc';
        rerender(<Harness />);
        expect(all().getAttribute('aria-checked')).toBe('false');

        fireEvent.click(all());
        expect(all().getAttribute('aria-checked')).toBe('true');
        expect(
            document.querySelector('[data-test="people-table-selection"]')
                ?.textContent,
        ).toBe('2 dari 2 baris dipilih');
    });
});
