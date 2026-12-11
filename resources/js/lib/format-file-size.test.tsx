import { describe, expect, it } from 'vite-plus/test';

import { formatFileSize } from '@/lib/format-file-size';

// D-187 (f): basis 1024 (sama dengan server: 10240 KB = 10 MB, D-184 b); < 1 MB → "{n} KB" dibulatkan ke atas (min 1 KB);
// ≥ 1 MB → satu desimal berkoma locale id tanpa ",0"; pemisah ribuan titik (design/05-ux-writing.md §15.3).
describe('formatFileSize (design/05-ux-writing.md §15.3, D-187 f)', () => {
    it('di bawah 1 MB → KB dibulatkan ke atas, minimal 1 KB', () => {
        expect(formatFileSize(0)).toBe('1 KB');
        expect(formatFileSize(1)).toBe('1 KB');
        expect(formatFileSize(1024)).toBe('1 KB');
        expect(formatFileSize(1025)).toBe('2 KB');
        expect(formatFileSize(512_000)).toBe('500 KB');
    });

    it('1 MB ke atas → MB satu desimal berkoma, tanpa ",0"', () => {
        expect(formatFileSize(1_048_576)).toBe('1 MB');
        expect(formatFileSize(1_258_291)).toBe('1,2 MB');
        expect(formatFileSize(1_572_864)).toBe('1,5 MB');
        expect(formatFileSize(10_485_760)).toBe('10 MB');
    });
});
