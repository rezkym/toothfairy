import { cleanup, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';

// Memuat potongan animasi gagal (hash berubah setelah deploy, jaringan putus).
vi.mock('@/components/data-table/data-table-empty-animation', () => {
    throw new Error('Failed to fetch dynamically imported module');
});

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/people' }),
}));

type Person = { id: number; name: string };

const columnHelper = createDataTableColumnHelper<Person>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', { id: 'name', header: 'Pasien' }),
]);

function EmptyHarness() {
    const table = useDataTable({
        columns,
        rows: [] as Person[],
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        selectable: false,
    });

    return (
        <DataTable
            table={table}
            data-test="people-table"
            emptyState={<p data-test="people-empty">Belum ada pasien.</p>}
        />
    );
}

afterEach(cleanup);

// Harapan: D-305 — animasi hanya hiasan; gagal dimuat tidak boleh menjatuhkan halaman: kalimat kosong tetap tampil dan
// kotak kosong seukuran animasi (aria-hidden) menggantikannya.
describe('animasi tabel kosong gagal dimuat (D-305)', () => {
    it('kalimat kosong tetap tampil dan tabel tidak jatuh; placeholder kosong aria-hidden menggantikan animasi', async () => {
        render(<EmptyHarness />);

        await waitFor(() => {
            expect(
                document.querySelector(
                    '[data-slot="table-empty-animation-placeholder"]',
                ),
            ).not.toBeNull();
        });
        const placeholder = document.querySelector(
            '[data-slot="table-empty-animation-placeholder"]',
        );
        expect(placeholder?.getAttribute('aria-hidden')).toBe('true');
        expect(placeholder?.className).toContain('size-28 md:size-36');
        expect(placeholder?.children).toHaveLength(0);
        expect(screen.getByText('Belum ada pasien.')).toBeTruthy();
        expect(screen.getByRole('table')).toBeTruthy();
    });
});
