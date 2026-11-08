import { describe, expect, it } from 'vite-plus/test';

import { formatLongDate, formatShortDate } from '@/lib/format-date';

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

describe('formatShortDate (design/07 §3: tanggal ringkas d MMM yyyy, locale id, D-71)', () => {
    it('memformat tanggal kalender Y-m-d tanpa bergeser hari', () => {
        expect(formatShortDate('2010-06-08')).toBe('8 Jun 2010');
        expect(formatShortDate('2012-02-29')).toBe('29 Feb 2012');
        expect(formatShortDate('2026-12-31')).toBe('31 Des 2026');
    });
});
