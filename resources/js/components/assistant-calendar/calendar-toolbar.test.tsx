import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { makeCalendar } from '@/components/assistant-calendar/calendar-fixtures';
import { CalendarToolbar } from '@/components/assistant-calendar/calendar-toolbar';
import type {
    CalendarDoctor,
    CalendarFilters,
} from '@/types/assistant-calendar';

const get = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: '/staff/dashboard' }),
}));

// Harapan: design/04 §14.2 (toolbar: "N janji temu" live region W2, "Hari ini" nonaktif bila date == calendar.today (S4),
// panah, tanggal, Hari/Minggu, Dokter, FreshnessIndicator), design/07 §2d (teks dan aria-label), D-286 (1)/D-301
// (nilai bawaan tidak ditulis ke URL), design/02 §9 (kotak ikon `--primary-soft` D-312 U4 (d)).
afterEach(() => {
    cleanup();
    get.mockReset();
});

const DOCTORS: CalendarDoctor[] = [
    { id: 3, display_name: 'drg. Rina', branches: [] },
    { id: 5, display_name: 'drg. Budi', branches: [] },
];
const DAY: CalendarFilters = {
    date: '2026-12-02',
    view: 'day',
    doctor_id: null,
};

function renderToolbar(
    filters: CalendarFilters = DAY,
    props: Partial<Parameters<typeof CalendarToolbar>[0]> = {},
) {
    const onRetry = vi.fn();

    render(
        <CalendarToolbar
            calendar={makeCalendar({ appointment_count: 5 })}
            filters={filters}
            doctors={DOCTORS}
            lastUpdatedAt="2026-11-30T07:32:05.000000Z"
            isStale={false}
            onRetry={onRetry}
            {...props}
        />,
    );

    return { onRetry };
}

const visited = (): { url: string; options: Record<string, unknown> } => ({
    url: get.mock.calls[0][0] as string,
    options: get.mock.calls[0][2] as Record<string, unknown>,
});

describe('CalendarToolbar — jumlah janji temu (W2)', () => {
    it('"N janji temu" dalam live region polite+atomic, angka tabular-nums, ikon dalam kotak primary-soft', () => {
        renderToolbar();

        const region = screen.getByText('5').closest('[aria-live]');

        expect(region?.getAttribute('aria-live')).toBe('polite');
        expect(region?.getAttribute('aria-atomic')).toBe('true');
        expect(region?.textContent).toBe('5 janji temu');
        expect(screen.getByText('5').className).toContain('tabular-nums');

        const box = document.querySelector('[data-test="calendar-count-icon"]');

        expect(box?.className).toContain('bg-primary-soft');
        expect(box?.className).toContain('size-10');
        expect(box?.className).toContain('rounded-lg');
        expect(box?.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
    });
});

describe('CalendarToolbar — navigasi tanggal lewat Inertia (D-286, D-301)', () => {
    it('"Hari ini" nonaktif bila date sama dengan calendar.today (hari ini di zona sumbu)', () => {
        renderToolbar({ ...DAY, date: '2026-11-30' });

        expect(
            (
                screen.getByRole('button', {
                    name: 'Hari ini',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('"Hari ini" aktif di tanggal lain dan mengirim date = calendar.today, tanpa query bawaan', () => {
        renderToolbar();

        fireEvent.click(screen.getByRole('button', { name: 'Hari ini' }));

        expect(visited().url).toBe('/staff/dashboard');
        expect(visited().options).toMatchObject({
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    });

    it('panah Hari: aria-label "Hari sebelumnya/berikutnya" dan geser satu hari', () => {
        renderToolbar();

        fireEvent.click(
            screen.getByRole('button', { name: 'Hari berikutnya' }),
        );
        expect(
            new URL(visited().url, 'http://x').searchParams.get('date'),
        ).toBe('2026-12-03');

        get.mockReset();
        fireEvent.click(
            screen.getByRole('button', { name: 'Hari sebelumnya' }),
        );
        expect(
            new URL(visited().url, 'http://x').searchParams.get('date'),
        ).toBe('2026-12-01');
    });

    it('Minggu: panah "Pekan …", geser 7 hari, view=week dan dokter tetap di URL', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        fireEvent.click(
            screen.getByRole('button', { name: 'Pekan berikutnya' }),
        );

        const params = new URL(visited().url, 'http://x').searchParams;

        expect(Object.fromEntries(params)).toEqual({
            date: '2026-12-09',
            view: 'week',
            doctor_id: '5',
        });
        expect(
            screen.getByRole('button', { name: 'Pekan sebelumnya' }),
        ).toBeTruthy();
    });

    it('panah ke hari ini kembali ke URL tanpa query (nilai bawaan tidak ditulis)', () => {
        renderToolbar({ ...DAY, date: '2026-12-01' });

        fireEvent.click(
            screen.getByRole('button', { name: 'Hari sebelumnya' }),
        );

        expect(visited().url).toBe('/staff/dashboard');
    });

    it('ToggleGroup Hari/Minggu (aria-label "Tampilan kalender"): Hari terpilih; Minggu → view=week, dokter bawaan tidak ditulis', () => {
        renderToolbar();

        const group = screen.getByRole('radiogroup', {
            name: 'Tampilan kalender',
        });

        expect(group).toBeTruthy();
        expect(
            screen
                .getByRole('radio', { name: 'Hari' })
                .getAttribute('aria-checked'),
        ).toBe('true');

        fireEvent.click(screen.getByRole('radio', { name: 'Minggu' }));

        expect(
            Object.fromEntries(new URL(visited().url, 'http://x').searchParams),
        ).toEqual({ date: '2026-12-02', view: 'week' });
    });

    it('memilih tampilan yang sudah aktif tidak berkunjung', () => {
        renderToolbar();

        fireEvent.click(screen.getByRole('radio', { name: 'Hari' }));

        expect(get).not.toHaveBeenCalled();
    });
});

describe('CalendarToolbar — filter dan kesegaran', () => {
    it('pemilih tanggal berlabel "Tanggal" dan filter "Dokter: Semua" (Hari)', () => {
        renderToolbar();

        expect(screen.getByRole('button', { name: /^Tanggal:/ })).toBeTruthy();
        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).textContent,
        ).toBe('Dokter: Semua');
    });

    it('Minggu: filter menampilkan dokter terpilih (wajib satu dokter)', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).textContent,
        ).toBe('Dokter: drg. Budi');
    });

    it('FreshnessIndicator: segar menampilkan jam zona sumbu; basi menampilkan "Muat ulang" yang memanggil onRetry', () => {
        const { onRetry } = renderToolbar();

        expect(screen.getByText('Diperbarui 14.32.05')).toBeTruthy();

        cleanup();
        const retry = renderToolbar(DAY, { isStale: true });

        fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }));

        expect(retry.onRetry).toHaveBeenCalledTimes(1);
        expect(onRetry).not.toHaveBeenCalled();
    });
});
