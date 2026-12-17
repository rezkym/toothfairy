import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { SessionPicker } from '@/components/appointments/session-picker';
import type { SessionPickerSession } from '@/components/appointments/session-picker';

// Harapan dari domains/04-booking/ui.md §3.1 (komposisi date-strip + doctor-chip + daftar session-card), domains/04-booking/ui.md §2 dan §6 (urutan
// desktop strip→chip, ponsel chip→strip), domains/03-schedule-sessions/ui.md §2 `public/schedule` (teks kosong) dan D-107 butir 2/3e.
const DATES = [
    { date: '2036-11-09', has_sessions: true, remaining_capacity: 5 },
    { date: '2036-11-10', has_sessions: true, remaining_capacity: 2 },
    { date: '2036-11-11', has_sessions: false, remaining_capacity: 0 },
];
const WINDOW = {
    min_date: '2036-11-09',
    max_date: '2037-11-09',
    branch_timezone: 'Asia/Jakarta',
    horizon_months: 12,
};
const DOCTORS = [
    { id: 1, display_name: 'drg. Rina Wijaya', remaining_capacity: 5 },
    { id: 2, display_name: 'drg. Budi', remaining_capacity: 0 },
];
const SESSION: SessionPickerSession = {
    id: 7,
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2036-11-09T01:00:00.000000Z',
    ends_at: '2036-11-09T05:00:00.000000Z',
    capacity: 5,
    remaining_capacity: 3,
    is_full: false,
    state: 'open',
    state_label: 'Dibuka',
    is_running: false,
    is_finished: false,
    can_book: true,
};

const mocks = vi.hoisted(() => ({ isMobile: false }));

vi.mock('@/hooks/use-mobile', () => ({
    useIsMobile: () => mocks.isMobile,
}));

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

afterEach(() => {
    cleanup();
    mocks.isMobile = false;
});

function renderPicker(
    overrides: Partial<Parameters<typeof SessionPicker>[0]> = {},
) {
    return render(
        <SessionPicker
            dates={DATES}
            bookingWindow={WINDOW}
            date="2036-11-09"
            onDateChange={() => {}}
            doctors={DOCTORS}
            branchName="Cabang Utama"
            doctorId={1}
            onDoctorChange={() => {}}
            sessions={[
                SESSION,
                {
                    ...SESSION,
                    id: 8,
                    starts_at: '2036-11-09T09:00:00.000000Z',
                    ends_at: '2036-11-09T13:00:00.000000Z',
                },
            ]}
            {...overrides}
        />,
    );
}

describe('SessionPicker — komposisi (domains/04-booking/ui.md §3.1)', () => {
    it('memuat strip tanggal, chip dokter, dan satu kartu per sesi', () => {
        renderPicker();

        expect(
            screen.getByRole('radiogroup', { name: 'Pilih tanggal' }),
        ).toBeTruthy();
        expect(
            screen.getByRole('radiogroup', { name: 'Pilih dokter' }),
        ).toBeTruthy();
        expect(byTest('session-card-7')).toBeTruthy();
        expect(byTest('session-card-8')).toBeTruthy();
        expect(screen.getByText('16.00–20.00 WIB')).toBeTruthy();
    });

    it('memilih tanggal dan dokter meneruskan ke callback', () => {
        const onDateChange = vi.fn();
        const onDoctorChange = vi.fn();
        renderPicker({ onDateChange, onDoctorChange });

        fireEvent.click(screen.getByRole('radio', { name: /drg\. Budi/ }));
        expect(onDoctorChange).toHaveBeenCalledWith(2);

        const tenth = screen
            .getAllByRole('radio')
            .find((radio) => radio.textContent?.includes('10'));
        fireEvent.click(tenth!);
        expect(onDateChange).toHaveBeenCalledWith('2036-11-10');
    });

    it.each([
        [true, ['Pilih dokter', 'Pilih tanggal']],
        [false, ['Pilih tanggal', 'Pilih dokter']],
    ])(
        'domains/04-booking/ui.md §2 dan §6: urutan DOM (= urutan fokus) ponsel chip→strip, desktop strip→chip (ponsel=%s)',
        (isMobile, order) => {
            mocks.isMobile = isMobile;
            renderPicker();

            expect(
                screen
                    .getAllByRole('radiogroup')
                    .map((group) => group.getAttribute('aria-label')),
            ).toEqual(order);
        },
    );

    it('D-107 butir 2: tanpa onSelectSession kartu baca-saja (tidak ada radiogroup sesi)', () => {
        renderPicker();

        expect(byTest('session-card-7').getAttribute('role')).toBeNull();
    });

    it('dengan onSelectSession kartu menjadi radio dan meneruskan pilihan', () => {
        const onSelectSession = vi.fn();
        renderPicker({ selectedSessionId: 8, onSelectSession });

        expect(byTest('session-card-8').getAttribute('aria-checked')).toBe(
            'true',
        );
        fireEvent.click(byTest('session-card-7'));
        expect(onSelectSession).toHaveBeenCalledWith(7);
    });

    it('domains/04-booking/ui.md §3.1 "Sudah terdaftar" [D-118 butir 4]: registeredPatientName diteruskan per sesi ke kartu', () => {
        const onSelectSession = vi.fn();
        renderPicker({
            onSelectSession,
            registeredPatientName: (id) => (id === 7 ? 'Siti Aminah' : null),
        });

        expect(byTest('session-card-7').textContent).toContain(
            'Siti Aminah sudah terdaftar di sesi ini',
        );
        expect(byTest('session-card-7').getAttribute('aria-disabled')).toBe(
            'true',
        );
        expect(byTest('session-card-8').textContent).not.toContain(
            'sudah terdaftar',
        );
        fireEvent.click(byTest('session-card-7'));
        expect(onSelectSession).not.toHaveBeenCalled();
    });
});

describe('SessionPicker — isi polling (domains/04-booking/ui.md §3.1, domains/03-schedule-sessions/ui.md §2, D-158 butir 2/5)', () => {
    it('selectedFooter tampil tepat setelah kartu terpilih saja, di luar tombol kartu', () => {
        renderPicker({
            selectedSessionId: 8,
            onSelectSession: () => {},
            selectedFooter: <div data-test="footer-probe">probe</div>,
        });

        const footer = byTest('footer-probe');

        expect(
            byTest('session-card-8').nextElementSibling?.contains(footer),
        ).toBe(true);
        expect(byTest('session-card-8').contains(footer)).toBe(false);
        expect(
            document.querySelectorAll('[data-test="footer-probe"]'),
        ).toHaveLength(1);
    });

    it('tanpa sesi terpilih selectedFooter tidak tampil', () => {
        renderPicker({
            onSelectSession: () => {},
            selectedFooter: <div data-test="footer-probe">probe</div>,
        });

        expect(document.querySelector('[data-test="footer-probe"]')).toBeNull();
    });

    it('renderSession mengganti kartu bawaan per sesi (kartu publik ter-poll)', () => {
        renderPicker({
            renderSession: (session) => (
                <p key={session.id} data-test={`custom-${session.id}`}>
                    {session.id}
                </p>
            ),
        });

        expect(byTest('custom-7').textContent).toBe('7');
        expect(byTest('custom-8').textContent).toBe('8');
        expect(
            document.querySelector('[data-test="session-card-7"]'),
        ).toBeNull();
    });
});

describe('SessionPicker — jadwal mundur (domains/05-queue/ui.md §4, D-716)', () => {
    const sessions = [{ ...SESSION, delay_minutes: 40 }];

    it('showDelay diteruskan ke kartu bawaan (halaman mendaftar pasien)', () => {
        renderPicker({ sessions, showDelay: true });

        expect(byTest('session-card-delay-7').textContent).toBe(
            'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.',
        );
    });

    it('tanpa showDelay (walk-in petugas) kartu bawaan tidak menampilkan kalimat', () => {
        renderPicker({ sessions });

        expect(
            document.querySelector('[data-test="session-card-delay-7"]'),
        ).toBeNull();
    });
});

describe('SessionPicker — kosong (domains/03-schedule-sessions/ui.md §2 `public/schedule`, D-107 3e)', () => {
    it('tanpa sesi pada tanggal terpilih: "Belum ada sesi pada tanggal ini."', () => {
        renderPicker({ sessions: [] });

        expect(
            screen.getByText('Belum ada sesi pada tanggal ini.'),
        ).toBeTruthy();
    });

    it('tanpa dokter/tanggal: strip & chip tidak tampil, teks kosong yang sama', () => {
        renderPicker({ doctors: [], dates: [], doctorId: null, sessions: [] });

        expect(screen.queryByRole('radiogroup')).toBeNull();
        expect(
            screen.getByText('Belum ada sesi pada tanggal ini.'),
        ).toBeTruthy();
    });
});
