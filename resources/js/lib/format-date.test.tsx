import { describe, expect, it } from 'vite-plus/test';

import { formatLongDate } from '@/lib/format-date';

describe('formatLongDate (design/07 §3: EEEE, d MMMM yyyy, locale id, zona klinik)', () => {
    it('memformat tanggal lengkap bahasa Indonesia', () => {
        expect(formatLongDate('2026-11-07T09:00:00.000000Z')).toBe(
            'Sabtu, 7 November 2026',
        );
    });

    it('mengonversi UTC ke zona klinik Asia/Jakarta (lewat tengah malam)', () => {
        expect(formatLongDate('2026-11-07T20:00:00.000000Z')).toBe(
            'Minggu, 8 November 2026',
        );
    });

    it('menerima zona lain secara eksplisit', () => {
        expect(formatLongDate('2026-11-07T20:00:00.000000Z', 'UTC')).toBe(
            'Sabtu, 7 November 2026',
        );
    });
});
