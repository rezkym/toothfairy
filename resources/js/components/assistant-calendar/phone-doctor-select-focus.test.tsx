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

import { CalendarDateTitle } from '@/components/assistant-calendar/calendar-date-title';
import { PhoneDoctorSelect } from '@/components/assistant-calendar/phone-doctor-select';
import type { SessionDoctor } from '@/components/sessions/session-options';

// 2026-11-30 05:00 UTC = Senin 30 November 2026 12.00 WIB.
const NOW = new Date('2026-11-30T05:00:00Z');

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

const DOCTORS: SessionDoctor[] = [
    { id: 7, display_name: 'drg. Rina Wijaya', branches: [] },
    { id: 8, display_name: 'drg. Budi Hartono', branches: [] },
];

/** Toolbar ponsel: pemilih dokter tanpa "Semua dokter" dan tanggal-judul pembuka kalender, berdampingan seperti di 390px. */
function renderToolbar() {
    render(
        <>
            <PhoneDoctorSelect
                label="Dokter"
                doctors={DOCTORS}
                value={7}
                onChange={vi.fn()}
            />
            <CalendarDateTitle
                title="Sen, 30 Nov"
                fullTitle="Senin, 30 November 2026"
                compact
                value="2026-11-30"
                today="2026-11-30"
                onChange={vi.fn()}
            />
        </>,
    );

    return {
        doctor: screen.getByRole('combobox', { name: 'Dokter' }),
        date: screen.getByRole('button', { name: /^Tanggal:/ }),
    };
}

function chooseDoctor(doctor: HTMLElement): void {
    fireEvent.keyDown(doctor, { key: 'Enter' });
    fireEvent.keyDown(
        screen.getByRole('option', { name: 'drg. Budi Hartono' }),
        { key: 'Enter' },
    );
}

/** Seperti mousedown + klik pengguna: fokus pindah ke tanggal-judul, lalu popover kalender terbuka. */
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

// Harapan: design/04-components/04-data-table.md §Filter pilihan (fokus yang sudah dipindahkan pengguna tidak direbut kembali oleh daftar
// pilihan, satu penjaga bersama di `resources/js/lib/select-focus.ts`, D-785) dan domains/08-assistant-calendar/ui.md §6.2: di ponsel memilih dokter
// lalu langsung membuka kalender tanggal-judul tidak boleh menutup kalender itu.
describe('PhoneDoctorSelect dan tanggal-judul berdampingan (D-785)', () => {
    it('F1: memilih dokter dengan keyboard lalu membuka kalender sebelum timer pemulihan fokus Select jalan — kalender tetap terbuka dan fokus tetap di dalamnya', () => {
        const { doctor, date } = renderToolbar();

        chooseDoctor(doctor);
        openCalendar(date);
        expect(isCalendarOpen()).toBe(true);

        runPendingTimers();

        expect(isCalendarOpen()).toBe(true);
        expect(document.activeElement).not.toBe(doctor);
        expect(
            document
                .querySelector('[role="dialog"]')
                ?.contains(document.activeElement),
        ).toBe(true);
    });

    it('F2: tanpa kontrol lain yang diberi fokus, fokus kembali ke pemicu dokter setelah memilih (keyboard)', () => {
        const { doctor } = renderToolbar();

        chooseDoctor(doctor);
        runPendingTimers();

        expect(document.activeElement).toBe(doctor);
    });

    it('F3: memilih lewat mouse dengan fokus masih di body sesudah daftar dilepas — fokus tetap kembali ke pemicu dokter', () => {
        const { doctor } = renderToolbar();

        fireEvent.pointerDown(doctor, {
            button: 0,
            ctrlKey: false,
            pointerType: 'mouse',
        });
        const option = screen.getByRole('option', {
            name: 'drg. Budi Hartono',
        });

        fireEvent.pointerUp(option, { pointerType: 'mouse' });
        fireEvent.click(option);

        expect(screen.queryByRole('option')).toBeNull();
        expect(document.activeElement).toBe(document.body);

        runPendingTimers();

        expect(document.activeElement).toBe(doctor);
    });
});
