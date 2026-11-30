import { describe, expect, it } from 'vite-plus/test';

import {
    calendarUrl,
    shiftDate,
} from '@/components/assistant-calendar/calendar-url';
import type { CalendarFilters } from '@/types/assistant-calendar';

// Harapan: design/04 §14.2 (query `date`, `view`, `doctor_id`; panah ±1 hari / ±7 hari), D-286 (1) dan D-301: nilai bawaan
// tidak ditulis ke URL; 03 §2.2 (bawaan `date` = hari ini di zona sumbu; `week` tanpa `doctor_id` = dokter pertama).
const CONTEXT = { today: '2026-11-30', firstDoctorId: 3 };
const DAY: CalendarFilters = {
    date: '2026-11-30',
    view: 'day',
    doctor_id: null,
};

function query(url: string): Record<string, string> {
    return Object.fromEntries(new URL(url, 'http://localhost').searchParams);
}

describe('calendarUrl (D-286, D-301)', () => {
    it('semua nilai bawaan: tanpa query', () => {
        expect(calendarUrl(DAY, {}, CONTEXT)).toBe('/staff/dashboard');
    });

    it('tanggal selain hari ini ditulis; hari ini (zona sumbu) tidak', () => {
        expect(
            query(calendarUrl(DAY, { date: '2026-12-01' }, CONTEXT)),
        ).toEqual({ date: '2026-12-01' });
        expect(
            calendarUrl(
                { ...DAY, date: '2026-12-01' },
                { date: '2026-11-30' },
                CONTEXT,
            ),
        ).toBe('/staff/dashboard');
    });

    it('tampilan Minggu ditulis; Hari (bawaan) tidak', () => {
        expect(query(calendarUrl(DAY, { view: 'week' }, CONTEXT))).toEqual({
            view: 'week',
        });
    });

    it('dokter dipilih di Hari ditulis; di Minggu dokter pertama (bawaan server) tidak', () => {
        expect(query(calendarUrl(DAY, { doctor_id: 5 }, CONTEXT))).toEqual({
            doctor_id: '5',
        });
        expect(
            query(
                calendarUrl(
                    DAY,
                    { view: 'week', doctor_id: 3 },
                    CONTEXT,
                ),
            ),
        ).toEqual({ view: 'week' });
        expect(
            query(
                calendarUrl(
                    DAY,
                    { view: 'week', doctor_id: 5 },
                    CONTEXT,
                ),
            ),
        ).toEqual({ view: 'week', doctor_id: '5' });
    });

    it('semua nilai berubah bersamaan', () => {
        expect(
            query(
                calendarUrl(
                    DAY,
                    { date: '2026-12-07', view: 'week', doctor_id: 5 },
                    CONTEXT,
                ),
            ),
        ).toEqual({ date: '2026-12-07', view: 'week', doctor_id: '5' });
    });
});

describe('shiftDate (panah ‹ ›)', () => {
    it('Hari: satu hari; Minggu: tujuh hari; lintas bulan dan tahun', () => {
        expect(shiftDate('2026-11-30', 'day', 1)).toBe('2026-12-01');
        expect(shiftDate('2026-11-30', 'day', -1)).toBe('2026-11-29');
        expect(shiftDate('2026-11-30', 'week', 1)).toBe('2026-12-07');
        expect(shiftDate('2026-01-03', 'week', -1)).toBe('2025-12-27');
    });
});
