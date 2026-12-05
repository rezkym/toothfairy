import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';

// Sumber harapan: D-271 butir 1-2 dan jawaban orchestrator jalur H (T13.8): `select.ids` = id baris terpilih yang MASIH
// ada di data, menurut urutan baris; `select.clear()` mengosongkan pilihan.
const { pageState } = vi.hoisted(() => ({
    pageState: { url: '/staff/people' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: pageState.url }),
}));

afterEach(() => {
    cleanup();
    pageState.url = '/staff/people';
});

type Person = { id: number; name: string };

const PEOPLE: Person[] = [
    { id: 1, name: 'Siti Aminah' },
    { id: 2, name: 'Budi Santoso' },
    { id: 3, name: 'Dewi Lestari' },
];

const columnHelper = createDataTableColumnHelper<Person>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', { id: 'name', header: 'Pasien' }),
]);

function Harness({ rows }: { rows: Person[] }) {
    const table = useDataTable({
        columns,
        rows,
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        getRowLabel: (person) => person.name,
    });

    return (
        <>
            <p data-test="selected-ids">{table.select?.ids.join(',')}</p>
            <button type="button" onClick={() => table.select?.clear()}>
                Kosongkan
            </button>
            <DataTable
                table={table}
                data-test="people-table"
                emptyState={<p>Belum ada pasien.</p>}
            />
        </>
    );
}

function selectedIds(): string | null | undefined {
    return document.querySelector('[data-test="selected-ids"]')?.textContent;
}

function check(name: string): void {
    fireEvent.click(screen.getByRole('checkbox', { name: `Pilih ${name}` }));
}

describe('useDataTable select.ids dan select.clear (D-271)', () => {
    it('tanpa pilihan ids kosong', () => {
        render(<Harness rows={PEOPLE} />);

        expect(selectedIds()).toBe('');
    });

    it('ids berisi id baris terpilih menurut urutan baris, bukan urutan klik', () => {
        render(<Harness rows={PEOPLE} />);

        check('Dewi Lestari');
        check('Siti Aminah');

        expect(selectedIds()).toBe('1,3');
    });

    it('pilih semua memasukkan seluruh id baris halaman', () => {
        render(<Harness rows={PEOPLE} />);

        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            }),
        );

        expect(selectedIds()).toBe('1,2,3');
    });

    it('baris yang sudah hilang dari data tidak ikut ids (polling)', () => {
        const { rerender } = render(<Harness rows={PEOPLE} />);
        check('Siti Aminah');
        check('Budi Santoso');

        rerender(<Harness rows={PEOPLE.slice(1)} />);

        expect(selectedIds()).toBe('2');
    });

    it('clear mengosongkan ids dan semua kotak pilih', () => {
        render(<Harness rows={PEOPLE} />);
        check('Siti Aminah');
        check('Budi Santoso');

        fireEvent.click(screen.getByRole('button', { name: 'Kosongkan' }));

        expect(selectedIds()).toBe('');
        expect(
            screen
                .getAllByRole('checkbox')
                .every((box) => box.getAttribute('aria-checked') === 'false'),
        ).toBe(true);
    });

    it('baris dapat dipilih lagi setelah clear', () => {
        render(<Harness rows={PEOPLE} />);
        check('Siti Aminah');
        fireEvent.click(screen.getByRole('button', { name: 'Kosongkan' }));

        check('Siti Aminah');

        expect(selectedIds()).toBe('1');
    });
});
