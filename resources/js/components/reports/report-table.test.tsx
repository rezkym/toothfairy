import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ReportTable } from '@/components/reports/report-table';

// D-255 + D-210 a + design/03 §6: tabel laporan memakai ui/table tetapi tetap tabel di semua lebar dan bergulir di
// bingkainya sendiri (pembungkus overflow dipasang pemanggil, bukan ui/table).
afterEach(() => cleanup());

function renderTable() {
    render(
        <ReportTable
            testId="report-doctors"
            title="Kunjungan per dokter"
            nameHeader="Dokter"
            rows={[{ key: 1, name: 'drg. Heidi', count: 1200 }]}
            emptyText="Belum ada kunjungan selesai pada rentang ini."
        />,
    );

    return screen.getByRole('table');
}

describe('ReportTable memakai ui/table (D-255) dan tetap bergulir di bingkainya (D-210 a)', () => {
    it('tabel kit dibungkus overflow-x-auto milik ReportTable', () => {
        const table = renderTable();

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(table.parentElement?.className).toContain('overflow-x-auto');
    });

    it('tetap tabel di ponsel: bukan blok/grid dua baris, kepala terlihat', () => {
        const table = renderTable();
        const classes = (element: Element | null) =>
            (element?.className ?? '').split(' ');

        expect(classes(table)).toContain('table');
        expect(classes(table)).not.toContain('block');
        expect(classes(table.querySelector('thead'))).toContain(
            'table-header-group',
        );
        expect(classes(table.querySelector('thead'))).not.toContain('sr-only');
        expect(classes(table.querySelector('tbody'))).toContain(
            'table-row-group',
        );
        expect(classes(table.querySelector('tbody tr'))).toContain('table-row');
        expect(classes(table.querySelector('tbody tr'))).not.toContain('grid');
    });

    it('kolom identitas menempel dan angka rata kanan tabular-nums', () => {
        renderTable();

        expect(
            screen.getByRole('columnheader', { name: 'Dokter' }).className,
        ).toContain('sticky');
        expect(screen.getByText('1.200').className).toContain('text-right');
        expect(screen.getByText('1.200').className).toContain('tabular-nums');
    });
});
