import { describe, expect, it } from 'vite-plus/test';

import { formatPhone } from '@/lib/format-phone';

// design/05-ux-writing.md §15.3: nomor HP tampil dikelompokkan, mulai `0` (contoh 0812 3456 7890); server mengirim 62… (D-49, D-80).
describe('formatPhone (design/05-ux-writing.md §15.3, D-80)', () => {
    it('mengubah 62… menjadi 0 berkelompok empat-empat', () => {
        expect(formatPhone('6281234567890')).toBe('0812 3456 7890');
    });

    it('kelompok terakhir menampung sisa digit untuk nomor lebih pendek dan lebih panjang', () => {
        expect(formatPhone('628123456789')).toBe('0812 3456 789');
        expect(formatPhone('62812345678901')).toBe('0812 3456 78901');
        expect(formatPhone('62812345678')).toBe('0812 3456 78');
    });

    it('nomor 62 + 8 digit (terpendek yang sah) tetap berkelompok', () => {
        expect(formatPhone('6281234567')).toBe('0812 3456 7');
    });
});
