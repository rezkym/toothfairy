import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import {
    ReportExportMenu,
    exportUrl,
} from '@/components/reports/report-export-menu';
import type { ReportFilterValues } from '@/components/reports/report-filters';

afterEach(cleanup);

const FILTERS: ReportFilterValues = {
    period: 'week',
    date_from: '2036-11-10',
    date_to: '2036-11-16',
    branch_id: 2,
    doctor_id: 3,
    status: null,
    source: 'online',
};

function query(url: string): Record<string, string> {
    const parsed = new URL(url, 'http://localhost');

    expect(parsed.pathname).toBe('/staff/reports/export');

    return Object.fromEntries(parsed.searchParams);
}

// domains/10-reports-audit/backend.md §2.2 [D-211]: query ekspor = filter TERPAKAI (aturan sama dengan URL halaman, D-210 b) + `format`.
// Mode periode mengirim `period` saja; rentang manual mengirim date_from/date_to tanpa `period`; null tidak dikirim.
describe('exportUrl (D-211, D-212)', () => {
    it('mode periode mengirim period saja beserta filter aktif, tanpa tanggal, lalu format', () => {
        expect(query(exportUrl(FILTERS, false, 'pdf'))).toEqual({
            period: 'week',
            branch_id: '2',
            doctor_id: '3',
            source: 'online',
            format: 'pdf',
        });
    });

    it('rentang manual mengirim date_from/date_to tanpa period', () => {
        expect(query(exportUrl(FILTERS, true, 'xlsx'))).toEqual({
            date_from: '2036-11-10',
            date_to: '2036-11-16',
            branch_id: '2',
            doctor_id: '3',
            source: 'online',
            format: 'xlsx',
        });
    });

    it('filter null ("Semua …") tidak dikirim dan format csv ikut', () => {
        expect(
            query(
                exportUrl(
                    {
                        ...FILTERS,
                        branch_id: null,
                        doctor_id: null,
                        source: null,
                        status: 'completed',
                    },
                    false,
                    'csv',
                ),
            ),
        ).toEqual({ period: 'week', status: 'completed', format: 'csv' });
    });
});

describe('ReportExportMenu (domains/10-reports-audit/ui.md §3.1, design/05-ux-writing.md §4)', () => {
    it('menampilkan pemicu "Ekspor" yang menutup menu (aria-haspopup menu)', () => {
        render(<ReportExportMenu filters={FILTERS} manualRange={false} />);

        const trigger = screen.getByRole('button', { name: 'Ekspor' });

        expect(trigger.getAttribute('aria-haspopup')).toBe('menu');
        expect(trigger.getAttribute('aria-expanded')).toBe('false');
        expect(trigger.getAttribute('data-test')).toBe('report-export');
    });

    // Dipindah dari Browser (D-402): REPORT-06, design/05-ux-writing.md §4, D-211 — teks baku tiga item, tautan biasa dengan atribut download
    // (bukan kunjungan Inertia), tanpa teks "Download", dan href = filter terpakai + format. Pembukaan menu lewat papan ketik.
    it('menu terbuka berisi tiga tautan unduh berteks baku, ber-download, dengan href = exportUrl filter terpakai', () => {
        render(<ReportExportMenu filters={FILTERS} manualRange={false} />);
        const trigger = screen.getByRole('button', { name: 'Ekspor' });

        fireEvent.keyDown(trigger, { key: 'Enter' });

        expect(trigger.getAttribute('aria-expanded')).toBe('true');
        const items = screen.getAllByRole('menuitem');

        expect(items.map((item) => item.textContent?.trim())).toEqual([
            'Ekspor PDF',
            'Ekspor Excel (XLSX)',
            'Ekspor CSV',
        ]);
        expect(
            items.map((item) => [
                item.getAttribute('data-test'),
                item.hasAttribute('download'),
                item.getAttribute('href'),
            ]),
        ).toEqual([
            ['report-export-pdf', true, exportUrl(FILTERS, false, 'pdf')],
            ['report-export-xlsx', true, exportUrl(FILTERS, false, 'xlsx')],
            ['report-export-csv', true, exportUrl(FILTERS, false, 'csv')],
        ]);
        expect(document.body.textContent).not.toContain('Download');
    });
});
