import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DateRangeFilter } from '@/components/date-range-filter';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/admin/audit-log' }),
}));

// 2026-11-30 20:00 UTC = Selasa 1 Desember 2026 03:00 WIB: "hari ini" menurut zona klinik (Asia/Jakarta) berbeda dari UTC
// dan dari New York (30 November 15:00), sehingga zona benar-benar diperiksa.
const NOW = new Date('2026-11-30T20:00:00Z');
const JAKARTA = 'Asia/Jakarta';

function stubViewport(phone: boolean) {
    vi.stubGlobal('matchMedia', () => ({
        matches: phone,
        addEventListener: () => undefined,
        removeEventListener: () => undefined,
    }));
}

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(NOW);
    stubViewport(false);
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

type Props = Partial<Parameters<typeof DateRangeFilter>[0]>;

function renderFilter(props: Props = {}) {
    const onChange = vi.fn();

    render(
        <DateRangeFilter
            id="filter-date"
            label="Tanggal"
            value={null}
            onChange={onChange}
            timeZone={JAKARTA}
            data-test="audit-log-filter-date"
            {...props}
        />,
    );

    return {
        onChange,
        trigger: screen.getByRole('button', { name: /^Tanggal:/ }),
    };
}

function open(trigger: HTMLElement) {
    fireEvent.click(trigger);
}

function preset(name: string): HTMLButtonElement {
    return screen.getByRole('button', { name }) as HTMLButtonElement;
}

/**
 * Tombol hari menurut tanggal "12 November 2026" (nama aksesibel "Kamis, 12 November 2026"; hari ini/terpilih diberi awalan atau
 * akhiran lain). Hari di tepi bulan tampil dua kali (bulan sendiri dan sebagai hari luar bulan di sebelahnya): kemunculan
 * pertama dipakai.
 */
function day(date: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${date}(,|$)`),
    })[0] as HTMLButtonElement;
}

function isOpen(): boolean {
    return document.querySelector('[role="dialog"]') !== null;
}

// Harapan: D-292 (1) dan design/04-components/04-data-table.md §Pemilih tanggal: satu tombol "Tanggal: {nilai}"; nilai = nama pilihan cepat bila rentang sama persis,
// selain itu "1 Nov – 12 Nov 2026" (satu hari "12 Nov 2026", tahun berbeda "28 Des 2026 – 3 Jan 2027"), tanpa nilai "Semua
// tanggal". design/05-ux-writing.md §7 memuat teks yang sama.
describe('DateRangeFilter label tombol (D-292 (1))', () => {
    it.each([
        ['tanpa nilai', null, 'Tanggal: Semua tanggal'],
        [
            'sama persis dengan "7 hari terakhir" menurut zona klinik',
            { from: '2026-11-25', to: '2026-12-01' },
            'Tanggal: 7 hari terakhir',
        ],
        [
            'sama persis dengan "Hari ini" menurut zona klinik',
            { from: '2026-12-01', to: '2026-12-01' },
            'Tanggal: Hari ini',
        ],
        [
            'rentang kustom di tahun yang sama',
            { from: '2026-11-01', to: '2026-11-12' },
            'Tanggal: 1 Nov – 12 Nov 2026',
        ],
        [
            'satu hari kustom',
            { from: '2026-11-12', to: '2026-11-12' },
            'Tanggal: 12 Nov 2026',
        ],
        [
            'rentang lintas tahun',
            { from: '2026-12-28', to: '2027-01-03' },
            'Tanggal: 28 Des 2026 – 3 Jan 2027',
        ],
    ])('%s', (_name, value, expected) => {
        const { trigger } = renderFilter({ value });

        expect(trigger.textContent).toBe(expected);
    });

    it('rentang 7 hari menurut UTC (bukan zona klinik) tidak dikenali sebagai "7 hari terakhir"', () => {
        const { trigger } = renderFilter({
            value: { from: '2026-11-24', to: '2026-11-30' },
        });

        expect(trigger.textContent).toBe('Tanggal: 24 Nov – 30 Nov 2026');
    });

    it('id dan data-test pada tombol; galat server di bawah tombol dengan aria-invalid dan aria-describedby', () => {
        const { trigger } = renderFilter({
            error: 'Tanggal akhir harus setelah tanggal mulai.',
        });

        expect(trigger.id).toBe('filter-date');
        expect(trigger.getAttribute('data-test')).toBe('audit-log-filter-date');
        expect(trigger.getAttribute('aria-invalid')).toBe('true');
        expect(trigger.getAttribute('aria-describedby')).toBe(
            'filter-date-error',
        );
        expect(
            screen
                .getByText('Tanggal akhir harus setelah tanggal mulai.')
                .closest('p')?.id,
        ).toBe('filter-date-error');
    });
});

// Harapan: D-292 (1), design/04-components/04-data-table.md §Pemilih tanggal dan design/05-ux-writing.md §7: grup "Pilihan cepat" berisi Hari ini, 7, 14, 30, 90 hari terakhir,
// Kustom; N hari terakhir = hari ini − (N−1) … hari ini menurut zona klinik; langsung berlaku dan menutup popover; nilai yang
// sama tidak dikirim ulang.
describe('DateRangeFilter pilihan cepat (D-292 (1), (3))', () => {
    it('popover tertutup sampai tombol diklik; isinya grup "Pilihan cepat" dengan enam tombol berurutan', () => {
        const { trigger } = renderFilter();

        expect(isOpen()).toBe(false);

        open(trigger);

        const group = screen.getByRole('group', { name: 'Pilihan cepat' });
        expect(
            [...group.querySelectorAll('button')].map(
                (button) => button.textContent,
            ),
        ).toEqual([
            'Hari ini',
            '7 hari terakhir',
            '14 hari terakhir',
            '30 hari terakhir',
            '90 hari terakhir',
            'Kustom',
        ]);
    });

    it.each([
        ['Hari ini', '2026-12-01', '2026-12-01'],
        ['7 hari terakhir', '2026-11-25', '2026-12-01'],
        ['14 hari terakhir', '2026-11-18', '2026-12-01'],
        ['30 hari terakhir', '2026-11-02', '2026-12-01'],
        ['90 hari terakhir', '2026-09-03', '2026-12-01'],
    ])(
        '"%s" = %s s/d %s (hari ini menurut zona klinik), langsung berlaku dan menutup popover',
        (name, from, to) => {
            const { onChange, trigger } = renderFilter();
            open(trigger);

            fireEvent.click(preset(name));

            expect(onChange).toHaveBeenCalledTimes(1);
            expect(onChange).toHaveBeenCalledWith({ from, to });
            expect(isOpen()).toBe(false);
        },
    );

    it('"Hari ini" mengikuti zona yang diberikan: New York masih 30 November', () => {
        const { onChange, trigger } = renderFilter({
            timeZone: 'America/New_York',
        });
        open(trigger);

        fireEvent.click(preset('Hari ini'));

        expect(onChange).toHaveBeenCalledWith({
            from: '2026-11-30',
            to: '2026-11-30',
        });
    });

    it('pilihan cepat yang sudah berlaku tidak dikirim ulang, popover tetap menutup', () => {
        const { onChange, trigger } = renderFilter({
            value: { from: '2026-11-25', to: '2026-12-01' },
        });
        open(trigger);

        fireEvent.click(preset('7 hari terakhir'));

        expect(onChange).not.toHaveBeenCalled();
        expect(isOpen()).toBe(false);
    });

    it('tombol pilihan cepat yang berlaku aria-pressed="true", yang lain "false"', () => {
        const { trigger } = renderFilter({
            value: { from: '2026-11-25', to: '2026-12-01' },
        });
        open(trigger);

        expect(
            [...document.querySelectorAll('[aria-pressed]')].map((button) => [
                button.textContent,
                button.getAttribute('aria-pressed'),
            ]),
        ).toEqual([
            ['Hari ini', 'false'],
            ['7 hari terakhir', 'true'],
            ['14 hari terakhir', 'false'],
            ['30 hari terakhir', 'false'],
            ['90 hari terakhir', 'false'],
            ['Kustom', 'false'],
        ]);
    });

    it('rentang yang bukan pilihan cepat: hanya "Kustom" yang aktif', () => {
        const { trigger } = renderFilter({
            value: { from: '2026-11-01', to: '2026-11-12' },
        });
        open(trigger);

        expect(
            [...document.querySelectorAll('[aria-pressed="true"]')].map(
                (button) => button.textContent,
            ),
        ).toEqual(['Kustom']);
    });
});

// Harapan: D-292 (1) dan design/04-components/04-data-table.md §Pemilih tanggal: kalender mode `range`; klik X lalu Y = rentang X–Y (urutan dibalik otomatis); klik
// tanggal yang sama dua kali = satu hari; kalimat bantuan `aria-live="polite"` setelah tanggal pertama; Senin di awal pekan,
// locale Indonesia; dua bulan mulai 768px, satu bulan di ponsel.
describe('DateRangeFilter kalender (D-292 (1))', () => {
    it('klik X lalu Y = rentang X–Y, langsung berlaku dan menutup popover', () => {
        const { onChange, trigger } = renderFilter();
        open(trigger);

        fireEvent.click(day('12 November 2026'));

        expect(onChange).not.toHaveBeenCalled();

        fireEvent.click(day('20 November 2026'));

        expect(onChange).toHaveBeenCalledTimes(1);
        expect(onChange).toHaveBeenCalledWith({
            from: '2026-11-12',
            to: '2026-11-20',
        });
        expect(isOpen()).toBe(false);
    });

    it('urutan dibalik otomatis: klik tanggal akhir dulu lalu tanggal awal', () => {
        const { onChange, trigger } = renderFilter();
        open(trigger);

        fireEvent.click(day('20 November 2026'));
        fireEvent.click(day('12 November 2026'));

        expect(onChange).toHaveBeenCalledWith({
            from: '2026-11-12',
            to: '2026-11-20',
        });
    });

    it('klik tanggal yang sama dua kali = satu hari', () => {
        const { onChange, trigger } = renderFilter();
        open(trigger);

        fireEvent.click(day('18 November 2026'));
        fireEvent.click(day('18 November 2026'));

        expect(onChange).toHaveBeenCalledWith({
            from: '2026-11-18',
            to: '2026-11-18',
        });
    });

    it('kalimat bantuan hanya setelah tanggal pertama diklik; hilang bila popover ditutup dan dibuka lagi', () => {
        const { trigger } = renderFilter();
        open(trigger);

        const hint = () =>
            document.querySelector('[aria-live="polite"]:not([role="status"])');

        expect(hint()?.textContent).toBe('');

        fireEvent.click(day('12 November 2026'));

        expect(hint()?.textContent).toBe(
            'Pilih tanggal akhir, atau klik tanggal yang sama untuk satu hari.',
        );
    });

    it('rentang yang sama dengan yang berlaku tidak dikirim ulang', () => {
        const { onChange, trigger } = renderFilter({
            value: { from: '2026-11-12', to: '2026-11-20' },
        });
        open(trigger);

        fireEvent.click(day('12 November 2026'));
        fireEvent.click(day('20 November 2026'));

        expect(onChange).not.toHaveBeenCalled();
        expect(isOpen()).toBe(false);
    });

    it('desktop/tablet: dua bulan, Senin di awal pekan, nama hari dan bulan bahasa Indonesia', () => {
        const { trigger } = renderFilter();
        open(trigger);

        expect(screen.getAllByRole('grid')).toHaveLength(2);
        expect(
            screen
                .getAllByRole('grid')
                .map((grid) => grid.getAttribute('aria-label')),
        ).toEqual(['November 2026', 'Desember 2026']);
        expect(
            [...document.querySelectorAll('th[aria-label]')]
                .slice(0, 7)
                .map((head) => head.getAttribute('aria-label')),
        ).toEqual([
            'Senin',
            'Selasa',
            'Rabu',
            'Kamis',
            'Jumat',
            'Sabtu',
            'Minggu',
        ]);
    });

    it('ponsel (<768px): satu bulan', () => {
        stubViewport(true);
        const { trigger } = renderFilter();
        open(trigger);

        expect(screen.getAllByRole('grid')).toHaveLength(1);
    });
});

// Harapan: D-292 (1) dan design/04-components/04-data-table.md §Pemilih tanggal: "Hapus tanggal" hanya bila ada nilai dan filter tidak `required`; Esc menutup dan
// fokus kembali ke tombol.
describe('DateRangeFilter hapus tanggal, required, Esc (D-292 (1))', () => {
    const VALUE = { from: '2026-11-12', to: '2026-11-20' };

    it('ada nilai dan tidak required: "Hapus tanggal" mengirim null dan menutup popover', () => {
        const { onChange, trigger } = renderFilter({ value: VALUE });
        open(trigger);

        fireEvent.click(screen.getByRole('button', { name: 'Hapus tanggal' }));

        expect(onChange).toHaveBeenCalledWith(null);
        expect(isOpen()).toBe(false);
    });

    it('tanpa nilai: tidak ada "Hapus tanggal"', () => {
        const { trigger } = renderFilter({ value: null });
        open(trigger);

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('required (Laporan): tidak ada "Hapus tanggal" walau ada nilai', () => {
        const { trigger } = renderFilter({ value: VALUE, required: true });
        open(trigger);

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('Esc menutup popover dan fokus kembali ke tombol', async () => {
        const { onChange, trigger } = renderFilter({ value: VALUE });
        open(trigger);
        expect(isOpen()).toBe(true);

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(isOpen()).toBe(false);
        await waitFor(() => expect(document.activeElement).toBe(trigger));
        expect(onChange).not.toHaveBeenCalled();
    });
});

// Harapan: D-292 (1) dan design/04-components/04-data-table.md §Pemilih tanggal: `maxDays`: pilihan cepat yang lebih panjang dari `maxDays` nonaktif; kalender
// membatasi pilihan ±(maxDays−1) hari dari tanggal pertama (Laporan: 366).
describe('DateRangeFilter maxDays (D-292 (1), D-295)', () => {
    it('maxDays 30: "90 hari terakhir" nonaktif; Hari ini, 7, 14, 30 hari tetap aktif', () => {
        const { trigger } = renderFilter({ maxDays: 30 });
        open(trigger);

        expect(preset('90 hari terakhir').disabled).toBe(true);

        for (const name of [
            'Hari ini',
            '7 hari terakhir',
            '14 hari terakhir',
            '30 hari terakhir',
        ]) {
            expect(preset(name).disabled).toBe(false);
        }
    });

    it('tanpa maxDays semua pilihan cepat aktif', () => {
        const { trigger } = renderFilter();
        open(trigger);

        expect(preset('90 hari terakhir').disabled).toBe(false);
    });

    it('maxDays 30: setelah 15 Nov diklik, 14 Des (29 hari kemudian) masih aktif dan 15 Des (30 hari kemudian) nonaktif', () => {
        const { trigger } = renderFilter({ maxDays: 30 });
        open(trigger);

        fireEvent.click(day('15 November 2026'));

        expect(day('14 Desember 2026').disabled).toBe(false);
        expect(day('15 Desember 2026').disabled).toBe(true);
    });

    it('maxDays 30: setelah 3 Des diklik, 4 Nov (29 hari sebelumnya) aktif dan 3 Nov nonaktif', () => {
        const { trigger } = renderFilter({ maxDays: 30 });
        open(trigger);

        fireEvent.click(day('3 Desember 2026'));

        expect(day('4 November 2026').disabled).toBe(false);
        expect(day('3 November 2026').disabled).toBe(true);
    });
});
