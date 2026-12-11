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

import {
    ReportFilters,
    isManualRange,
    reportsUrl,
} from '@/components/reports/report-filters';
import type { ReportFilterValues } from '@/components/reports/report-filters';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/reports?period=week' },
}));

// D-295: bar atas `DataTableToolbar` membaca `usePage().url`; pemilih tanggal memakai zona klinik (`clinicTimezone`).
vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: pageState.url,
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/reports?period=week';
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
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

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

// domains/10-reports-audit/ui.md §2.1 + D-210 (b): segmented mengirim `period` saja (server menghitung rentang), tanggal mengirim rentang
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

describe('ReportFilters segmented Periode (domains/10-reports-audit/ui.md §2.1, D-210)', () => {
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

// D-295 (+ D-291, D-292): Laporan memakai bar atas yang sama tanpa cari; segmen Periode tetap (D-210 b) berdampingan dengan
// satu tombol rentang `required` (maks. 366 hari) dan filter berlabel di dalam pemicu; teks "Tanggal mulai"/"Tanggal akhir"
// tidak tampil di halaman; Periode mengirim `period` saja, rentang mengirim `date_from`/`date_to` tanpa `period`.
describe('ReportFilters bar atas (D-295, D-291, D-292)', () => {
    function renderFilters(
        overrides: Partial<Parameters<typeof ReportFilters>[0]> = {},
    ) {
        return render(
            <ReportFilters
                filters={FILTERS}
                manualRange={false}
                options={OPTIONS}
                errors={{}}
                {...overrides}
            />,
        );
    }

    it('D-295: label "Periode" terlihat di kiri segmen; satu tombol rentang "Tanggal: …" menampilkan rentang berlaku dari server; tanpa kolom cari, input tanggal, atau teks "Tanggal mulai/akhir"', () => {
        renderFilters();

        expect(screen.getByText('Periode').id).toBe('report-period-label');
        const date = screen.getByRole('button', { name: /^Tanggal:/ });

        expect(date.textContent).toBe('Tanggal: 10 Nov – 16 Nov 2036');
        expect(date.getAttribute('data-test')).toBe('report-filter-date');
        expect(screen.queryByRole('search')).toBeNull();
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(screen.queryByText('Tanggal mulai')).toBeNull();
        expect(screen.queryByText('Tanggal akhir')).toBeNull();
    });

    it('D-291: filter Cabang, Dokter, Status, Sumber berlabel di dalam pemicu menurut nilai berlaku', () => {
        renderFilters();

        expect(
            screen.getByRole('combobox', { name: 'Cabang' }).textContent,
        ).toBe('Cabang: Cabang Cempaka');
        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).textContent,
        ).toBe('Dokter: drg. Rina Wijaya');
        expect(
            screen.getByRole('combobox', { name: 'Status' }).textContent,
        ).toBe('Status: Semua');
        expect(
            screen.getByRole('combobox', { name: 'Sumber' }).textContent,
        ).toBe('Sumber: Online');
    });

    it('D-295: rentang wajib, jadi tidak ada "Hapus tanggal" di popover; pilihan cepat "Hari ini" mengirim date_from/date_to tanpa period beserta filter lain', () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2036-11-16T03:00:00Z'));
        renderFilters();

        fireEvent.click(screen.getByRole('button', { name: /^Tanggal:/ }));
        expect(
            screen.queryByRole('button', { name: 'Hapus tanggal' }),
        ).toBeNull();

        fireEvent.click(
            within(
                screen.getByRole('group', { name: 'Pilihan cepat' }),
            ).getByRole('button', { name: 'Hari ini' }),
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({
            date_from: '2036-11-16',
            date_to: '2036-11-16',
            branch_id: '2',
            doctor_id: '3',
            source: 'online',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    });

    it('D-210 b, D-295: memilih segmen Periode "Bulan" mengirim period saja beserta filter lain, tanpa tanggal', () => {
        renderFilters({ manualRange: true });

        fireEvent.click(screen.getByRole('radio', { name: 'Bulan' }));

        expect(query(get.mock.calls[0][0])).toEqual({
            period: 'month',
            branch_id: '2',
            doctor_id: '3',
            source: 'online',
        });
    });

    it('D-291: memilih "Semua sumber" membuang source; filter lain dan mode periode tetap', () => {
        renderFilters();

        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Sumber' }), {
            key: 'Enter',
        });
        fireEvent.keyDown(
            screen.getByRole('option', { name: 'Semua sumber' }),
            { key: 'Enter' },
        );

        expect(query(get.mock.calls[0][0])).toEqual({
            period: 'week',
            branch_id: '2',
            doctor_id: '3',
        });
    });

    it('D-291: "Reset" tampil bila ada filter di URL dan membuang period, tanggal, dan filter pilihan', () => {
        pageState.url =
            '/staff/reports?period=week&branch_id=2&doctor_id=3&source=online';
        renderFilters();

        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/reports');
        expect(get.mock.calls[0][1]).toEqual({});
        expect(get.mock.calls[0][2]).toMatchObject({ replace: true });
    });

    it('D-295: galat server rentang tampil di bawah tombol tanggal (aria-invalid, aria-describedby)', () => {
        renderFilters({
            errors: { date_to: 'Rentang laporan maksimal 366 hari.' },
        });

        const date = screen.getByRole('button', { name: /^Tanggal:/ });

        expect(date.getAttribute('aria-invalid')).toBe('true');
        expect(date.getAttribute('aria-describedby')).toBe('report-date-error');
        expect(
            document.getElementById('report-date-error')?.textContent,
        ).toContain('Rentang laporan maksimal 366 hari.');
    });
});
