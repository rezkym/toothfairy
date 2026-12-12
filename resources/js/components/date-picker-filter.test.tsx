import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DatePickerFilter } from '@/components/date-picker-filter';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/approvals' }),
}));

// 2026-11-30 20:00 UTC = Selasa 1 Desember 2026 03:00 WIB: "Hari ini" dan "Besok" menurut zona klinik, bukan UTC.
const NOW = new Date('2026-11-30T20:00:00Z');
const JAKARTA = 'Asia/Jakarta';

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(NOW);
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

function renderFilter(
    props: Partial<Parameters<typeof DatePickerFilter>[0]> = {},
) {
    const onChange = vi.fn();

    render(
        <DatePickerFilter
            id="filter-date"
            label="Tanggal"
            value={null}
            onChange={onChange}
            timeZone={JAKARTA}
            data-test="approval-filter-date"
            {...props}
        />,
    );

    const trigger = screen.getByRole('button', { name: /^Tanggal:/ });

    return { onChange, trigger };
}

function isOpen(): boolean {
    return document.querySelector('[role="dialog"]') !== null;
}

/** Hari di tepi bulan tampil dua kali (juga sebagai hari luar bulan); kemunculan pertama dipakai. */
function day(date: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${date}(,|$)`),
    })[0] as HTMLButtonElement;
}

// Harapan: D-292 (2) dan design/04-components/04-data-table.md §Pemilih tanggal: satu tanggal; teks tombol = nama pilihan cepat atau tanggal ringkas ("Tanggal:
// 12 Nov 2026"); tanpa nilai "Tanggal: Semua tanggal" (Persetujuan, D-121).
describe('DatePickerFilter label tombol (D-292 (2))', () => {
    it.each([
        ['tanpa nilai', null, 'Tanggal: Semua tanggal'],
        ['hari ini menurut zona klinik', '2026-12-01', 'Tanggal: Hari ini'],
        ['besok menurut zona klinik', '2026-12-02', 'Tanggal: Besok'],
        ['tanggal lain', '2026-11-12', 'Tanggal: 12 Nov 2026'],
    ])('%s', (_name, value, expected) => {
        const { trigger } = renderFilter({ value });

        expect(trigger.textContent).toBe(expected);
        expect(trigger.id).toBe('filter-date');
        expect(trigger.getAttribute('data-test')).toBe('approval-filter-date');
    });

    it('galat server di bawah tombol dengan aria-invalid dan aria-describedby', () => {
        const { trigger } = renderFilter({ error: 'Tanggal tidak valid.' });

        expect(trigger.getAttribute('aria-invalid')).toBe('true');
        expect(trigger.getAttribute('aria-describedby')).toBe(
            'filter-date-error',
        );
    });
});

// Harapan: D-292 (2): pilihan cepat Hari ini dan Besok (menurut zona klinik) + kalender mode `single`; memilih langsung
// berlaku dan menutup popover; nilai yang sama tidak dikirim ulang.
describe('DatePickerFilter pilihan cepat dan kalender (D-292 (2), (3))', () => {
    it('grup "Pilihan cepat" hanya berisi "Hari ini" dan "Besok"', () => {
        const { trigger } = renderFilter();

        fireEvent.click(trigger);

        const group = screen.getByRole('group', { name: 'Pilihan cepat' });
        expect(
            [...group.querySelectorAll('button')].map(
                (button) => button.textContent,
            ),
        ).toEqual(['Hari ini', 'Besok']);
    });

    it.each([
        ['Hari ini', '2026-12-01'],
        ['Besok', '2026-12-02'],
    ])('"%s" mengirim %s dan menutup popover', (name, expected) => {
        const { onChange, trigger } = renderFilter();
        fireEvent.click(trigger);

        fireEvent.click(screen.getByRole('button', { name }));

        expect(onChange).toHaveBeenCalledTimes(1);
        expect(onChange).toHaveBeenCalledWith(expected);
        expect(isOpen()).toBe(false);
    });

    it('pilihan cepat yang berlaku aria-pressed="true"', () => {
        const { trigger } = renderFilter({ value: '2026-12-02' });
        fireEvent.click(trigger);

        expect(
            [...document.querySelectorAll('[aria-pressed]')].map((button) => [
                button.textContent,
                button.getAttribute('aria-pressed'),
            ]),
        ).toEqual([
            ['Hari ini', 'false'],
            ['Besok', 'true'],
        ]);
    });

    it('nilai yang sudah berlaku tidak dikirim ulang, popover tetap menutup', () => {
        const { onChange, trigger } = renderFilter({ value: '2026-12-01' });
        fireEvent.click(trigger);

        fireEvent.click(screen.getByRole('button', { name: 'Hari ini' }));

        expect(onChange).not.toHaveBeenCalled();
        expect(isOpen()).toBe(false);
    });

    it('kalender satu tanggal: satu bulan; klik tanggal mengirim Y-m-d dan menutup popover', () => {
        const { onChange, trigger } = renderFilter();
        fireEvent.click(trigger);

        expect(screen.getAllByRole('grid')).toHaveLength(1);

        fireEvent.click(day('18 Desember 2026'));

        expect(onChange).toHaveBeenCalledWith('2026-12-18');
        expect(isOpen()).toBe(false);
    });
});

// Harapan: D-292 (2): Persetujuan tidak `required` ("Semua tanggal" + "Hapus tanggal", kosong = semua tanggal, D-121); Sesi
// `required` (selalu ada satu tanggal, tanpa "Hapus tanggal").
describe('DatePickerFilter required dan "Hapus tanggal" (D-292 (2), D-121)', () => {
    it('tidak required dan ada nilai: "Hapus tanggal" mengirim null dan menutup popover', () => {
        const { onChange, trigger } = renderFilter({ value: '2026-11-12' });
        fireEvent.click(trigger);

        fireEvent.click(screen.getByRole('button', { name: 'Hapus tanggal' }));

        expect(onChange).toHaveBeenCalledWith(null);
        expect(isOpen()).toBe(false);
    });

    it('tidak required tanpa nilai ("Semua tanggal"): tidak ada "Hapus tanggal"', () => {
        const { trigger } = renderFilter({ value: null });
        fireEvent.click(trigger);

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('required (Sesi): tidak ada "Hapus tanggal" walau ada nilai', () => {
        const { trigger } = renderFilter({
            value: '2026-11-12',
            required: true,
        });
        fireEvent.click(trigger);

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });
});
