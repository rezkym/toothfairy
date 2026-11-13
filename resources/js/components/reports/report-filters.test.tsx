import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    ReportFilters,
    isManualRange,
    reportsUrl,
} from '@/components/reports/report-filters';
import type { ReportFilterValues } from '@/components/reports/report-filters';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
}));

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

const OPTIONS = {
    branches: [{ id: 2, name: 'Cabang Cempaka' }],
    doctors: [{ id: 3, display_name: 'drg. Rina Wijaya' }],
    statuses: [{ value: 'completed', label: 'Selesai' }],
    sources: [{ value: 'online', label: 'Online' }],
};

function query(url: string): Record<string, string> {
    const parsed = new URL(url, 'http://localhost');

    expect(parsed.pathname).toBe('/staff/reports');

    return Object.fromEntries(parsed.searchParams);
}

// design/06 §4 + D-210 (b): segmented mengirim `period` saja (server menghitung rentang), tanggal mengirim rentang
// tanpa `period`, pilihan "Semua …" (null) menghapus param; filter lain yang aktif selalu ikut.
describe('reportsUrl (D-210 b)', () => {
    it('memilih periode mengirim period saja beserta filter lain, tanggal dibuang', () => {
        expect(query(reportsUrl(FILTERS, true, { period: 'day' }))).toEqual({
            period: 'day',
            branch_id: '2',
            doctor_id: '3',
            source: 'online',
        });
    });

    it('mengubah tanggal mengirim pasangan rentang tanpa period', () => {
        expect(
            query(reportsUrl(FILTERS, false, { date_to: '2036-11-12' })),
        ).toEqual({
            date_from: '2036-11-10',
            date_to: '2036-11-12',
            branch_id: '2',
            doctor_id: '3',
            source: 'online',
        });
    });

    it('filter lain mempertahankan mode: rentang manual tetap rentang, periode tetap periode', () => {
        expect(
            query(reportsUrl(FILTERS, true, { status: 'completed' })),
        ).toEqual({
            date_from: '2036-11-10',
            date_to: '2036-11-16',
            branch_id: '2',
            doctor_id: '3',
            status: 'completed',
            source: 'online',
        });
        expect(
            query(
                reportsUrl({ ...FILTERS, period: 'month' }, false, {
                    status: 'completed',
                }),
            ),
        ).toEqual({
            period: 'month',
            branch_id: '2',
            doctor_id: '3',
            status: 'completed',
            source: 'online',
        });
    });

    it('pilihan "Semua …" (null) menghapus param', () => {
        expect(
            query(
                reportsUrl(FILTERS, false, {
                    branch_id: null,
                    doctor_id: null,
                    source: null,
                }),
            ),
        ).toEqual({ period: 'week' });
    });
});

describe('isManualRange (D-210 b)', () => {
    it('benar hanya bila URL halaman memuat date_from', () => {
        expect(
            isManualRange(
                '/staff/reports?date_from=2036-11-10&date_to=2036-11-16',
            ),
        ).toBe(true);
        expect(isManualRange('/staff/reports?period=day')).toBe(false);
        expect(isManualRange('/staff/reports')).toBe(false);
    });
});

describe('ReportFilters segmented Periode (design/06 §4, D-210)', () => {
    it('periode terpakai menjadi pilihan aktif bila bukan rentang manual', () => {
        render(
            <ReportFilters
                filters={{ ...FILTERS, period: 'month' }}
                manualRange={false}
                options={OPTIONS}
                errors={{}}
            />,
        );

        const group = screen.getByRole('radiogroup', { name: 'Periode' });

        expect(
            [...group.querySelectorAll('button')].map((item) => [
                item.textContent,
                item.getAttribute('data-state'),
            ]),
        ).toEqual([
            ['Hari', 'off'],
            ['Minggu', 'off'],
            ['Bulan', 'on'],
        ]);
    });

    it('rentang manual: tidak ada pilihan aktif', () => {
        render(
            <ReportFilters
                filters={FILTERS}
                manualRange
                options={OPTIONS}
                errors={{}}
            />,
        );

        expect(
            screen
                .getByRole('radiogroup', { name: 'Periode' })
                .querySelectorAll('[data-state="on"]'),
        ).toHaveLength(0);
    });
});
