import { describe, expect, it } from 'vite-plus/test';

import { sessionsUrl, sortParams } from '@/components/sessions/session-filters';
import type { SessionFilters } from '@/components/sessions/session-options';

// Harapan: jawaban orchestrator Q3 (D-265): sort dan direction di URL terbawa saat filter Tanggal/Dokter/Cabang berubah
// dan saat sheet disimpan; page dibuang; kata cari tetap terbawa (D-100, D-255).
const FILTERS: SessionFilters = {
    date: '2036-11-10',
    doctor_id: 3,
    branch_id: null,
    q: 'Melati',
};

describe('sortParams (Q3)', () => {
    it('hanya mengambil sort dan direction dari query URL', () => {
        expect(
            sortParams({
                date: '2036-11-10',
                q: 'Melati',
                page: '3',
                sort: 'doctor',
                direction: 'desc',
            }),
        ).toEqual({ sort: 'doctor', direction: 'desc' });
    });

    it('tanpa sort di URL: kosong (urutan bawaan)', () => {
        expect(sortParams({ date: '2036-11-10', direction: 'desc' })).toEqual(
            {},
        );
    });
});

describe('sessionsUrl (D-100, D-255, Q3)', () => {
    it('membawa filter, q, dan urutan aktif; tanpa page', () => {
        const url = new URL(
            sessionsUrl(FILTERS, { sort: 'doctor', direction: 'desc' }),
            'http://localhost',
        );

        expect(url.pathname).toBe('/staff/sessions');
        expect(Object.fromEntries(url.searchParams)).toEqual({
            date: '2036-11-10',
            doctor_id: '3',
            q: 'Melati',
            sort: 'doctor',
            direction: 'desc',
        });
    });

    it('tanpa urutan aktif: tidak ada sort/direction di URL', () => {
        const url = new URL(sessionsUrl(FILTERS, {}), 'http://localhost');

        expect(url.searchParams.has('sort')).toBe(false);
        expect(url.searchParams.has('direction')).toBe(false);
    });
});
