import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ReportTable } from '@/components/reports/report-table';
import { expectEmptyTable } from '@/test-support/ui/empty-table-expectation';

// D-255 + D-210 a + design/03-layout-navigation.md §6: tabel laporan memakai ui/table tetapi tetap tabel di semua lebar dan bergulir di
// bingkainya sendiri (bingkai `ui/table` adalah kontainer gulir, D-273; tanpa pembungkus overflow kedua). Kosong tetap
// tabel (D-273).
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
    it('tabel kit bergulir di bingkainya sendiri, tanpa pembungkus overflow kedua', () => {
        const table = renderTable();
        const frame = table.parentElement;

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(frame?.getAttribute('data-slot')).toBe('table-frame');
        expect(frame?.className).toContain('overflow-x-auto');
        expect(frame?.parentElement?.className.split(' ') ?? []).not.toContain(
            'overflow-x-auto',
        );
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

    it('judul tanpa garis lama --rule; kolom menempel menyatu dengan latar judul md:bg-muted', () => {
        renderTable();

        const head = screen.getByRole('columnheader', { name: 'Dokter' });

        expect(head.parentElement?.className).not.toContain('border-rule');
        expect(head.className).toContain('md:bg-muted');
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

describe('ReportTable kosong tetap berbentuk tabel (D-273)', () => {
    it('judul dua kolom tetap ada dan satu baris isi memuat kalimat kosong ber-data-test {testId}-empty', () => {
        render(
            <ReportTable
                testId="report-doctors"
                title="Kunjungan per dokter"
                nameHeader="Dokter"
                rows={[]}
                emptyText="Belum ada kunjungan selesai pada rentang ini."
            />,
        );

        expectEmptyTable(
            screen.getByRole('table'),
            2,
            'report-doctors-empty',
            'Belum ada kunjungan selesai pada rentang ini.',
        );
    });
});
