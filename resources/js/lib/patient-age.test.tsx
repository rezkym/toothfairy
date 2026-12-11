import { describe, expect, it } from 'vite-plus/test';

import { formatPatientAge } from '@/lib/patient-age';

// D-133 butir 8 (design/03-layout-navigation.md §5 contoh "34 th"; domains/01-auth-account/backend.md §5 D-132: umur dihitung UI dari `birth_date`
// `YYYY-MM-DD` tanpa zona + shared `clinicTimezone`): "{n} th" bila >= 1 tahun, "{n} bln" bila < 1 tahun.
const JAKARTA = 'Asia/Jakarta';

describe('formatPatientAge (D-133 butir 8)', () => {
    it('>= 1 tahun penuh → "{n} th"', () => {
        const now = new Date('2026-11-11T03:00:00Z'); // 11 Nov 2026 10.00 WIB

        expect(formatPatientAge('1990-01-02', JAKARTA, now)).toBe('36 th');
    });

    it('tepat pada hari ulang tahun sudah bertambah, sehari sebelumnya belum', () => {
        const now = new Date('2026-11-11T03:00:00Z');

        expect(formatPatientAge('1990-11-11', JAKARTA, now)).toBe('36 th');
        expect(formatPatientAge('1990-11-12', JAKARTA, now)).toBe('35 th');
    });

    it('< 1 tahun → "{n} bln" bulan penuh', () => {
        const now = new Date('2026-11-11T03:00:00Z');

        expect(formatPatientAge('2026-03-12', JAKARTA, now)).toBe('7 bln');
        expect(formatPatientAge('2026-03-11', JAKARTA, now)).toBe('8 bln');
        expect(formatPatientAge('2026-11-11', JAKARTA, now)).toBe('0 bln');
        expect(formatPatientAge('2025-11-12', JAKARTA, now)).toBe('11 bln');
        expect(formatPatientAge('2025-11-11', JAKARTA, now)).toBe('1 th');
    });

    it('hari ini dibaca di zona klinik: 20.00 UTC tanggal 10 sudah tanggal 11 di WIB', () => {
        const now = new Date('2026-11-10T20:00:00Z');

        expect(formatPatientAge('1990-11-11', JAKARTA, now)).toBe('36 th');
        expect(formatPatientAge('1990-11-11', 'UTC', now)).toBe('35 th');
    });
});
