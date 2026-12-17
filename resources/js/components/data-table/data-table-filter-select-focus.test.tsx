import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import { DatePickerFilter } from '@/components/date-picker-filter';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/approvals' }),
}));

// 2026-11-30 20:00 UTC = Selasa 1 Desember 2026 03:00 WIB.
const NOW = new Date('2026-11-30T20:00:00Z');

beforeEach(() => {
    // Radix mengembalikan fokus ke pemicu Select lewat `setTimeout(…, 0)` setelah daftar pilihan dilepas; timer palsu
    // membuat urutan "kalender dibuka dulu, timer pemulihan fokus belakangan" pasti, bukan balapan.
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
    vi.setSystemTime(NOW);
    // jsdom tidak punya API pointer capture dan scrollIntoView yang dipakai Radix Select pada interaksi mouse.
    Element.prototype.hasPointerCapture = () => false;
    Element.prototype.releasePointerCapture = () => undefined;
    Element.prototype.scrollIntoView = () => undefined;
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

function renderFilters() {
    render(
        <>
            <DataTableFilterSelect
                id="filter-branch"
                label="Cabang"
                allLabel="Semua cabang"
                value={null}
                options={[{ value: '1', label: 'Cabang Cempaka' }]}
                onChange={vi.fn()}
            />
            <DatePickerFilter
                id="filter-date"
                label="Tanggal"
                value="2036-11-12"
                onChange={vi.fn()}
                timeZone="Asia/Jakarta"
            />
        </>,
    );

    return {
        branch: screen.getByRole('combobox', { name: 'Cabang' }),
        date: screen.getByRole('button', { name: /^Tanggal:/ }),
    };
}

function chooseBranch(branch: HTMLElement): void {
    fireEvent.keyDown(branch, { key: 'Enter' });
    fireEvent.keyDown(screen.getByRole('option', { name: 'Cabang Cempaka' }), {
        key: 'Enter',
    });
}

/** Seperti mousedown + klik pengguna: fokus pindah ke pemicu, lalu popover terbuka. */
function openCalendar(date: HTMLElement): void {
    date.focus();
    fireEvent.click(date);
}

function runPendingTimers(): void {
    act(() => {
        vi.advanceTimersByTime(10);
    });
}

const isCalendarOpen = (): boolean =>
    document.querySelector('[role="dialog"]') !== null;

// Harapan: design/04-components/04-data-table.md §Pemilih tanggal (Esc/fokus dan pemicu) dan §Filter pilihan: memilih
// filter pilihan lalu langsung membuka kalender Tanggal (Persetujuan: Dokter, Cabang → Tanggal; Audit log: Jenis log →
// Tanggal) tidak boleh menutup kalender; fokus yang sudah dipindahkan pengguna tidak direbut kembali oleh daftar pilihan.
describe('DataTableFilterSelect dan filter tanggal berdampingan (design/04-components/04-data-table.md §Pemilih tanggal)', () => {
    it('kalender yang dibuka sebelum timer pemulihan fokus Select jalan tetap terbuka, fokus tetap di kalender', () => {
        const { branch, date } = renderFilters();

        chooseBranch(branch);
        openCalendar(date);
        expect(isCalendarOpen()).toBe(true);

        runPendingTimers();

        expect(isCalendarOpen()).toBe(true);
        expect(document.activeElement).not.toBe(branch);
        expect(
            document
                .querySelector('[role="dialog"]')
                ?.contains(document.activeElement),
        ).toBe(true);
    });

    it('tanpa kontrol lain yang diberi fokus, fokus kembali ke pemicu Select setelah memilih (keyboard)', () => {
        const { branch } = renderFilters();

        chooseBranch(branch);
        runPendingTimers();

        expect(document.activeElement).toBe(branch);
    });

    it('memilih lewat mouse dengan fokus masih di body sesudah daftar dilepas: fokus tetap kembali ke pemicu Select', () => {
        const { branch } = renderFilters();

        fireEvent.pointerDown(branch, {
            button: 0,
            ctrlKey: false,
            pointerType: 'mouse',
        });
        const option = screen.getByRole('option', { name: 'Cabang Cempaka' });

        fireEvent.pointerUp(option, { pointerType: 'mouse' });
        fireEvent.click(option);

        // Daftar sudah lepas: elemen di dalamnya tidak dibaca sebagai fokus yang dipindahkan pengguna.
        expect(screen.queryByRole('option')).toBeNull();
        expect(document.activeElement).toBe(document.body);

        runPendingTimers();

        expect(document.activeElement).toBe(branch);
    });
});
