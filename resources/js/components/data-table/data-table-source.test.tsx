import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-265 (token + komponen kit), 06-code-style.md §A2, §C2, §C6, §F3. Memindai berkas produksi
// `components/data-table` (bukan test): tanpa elemen native yang punya padanan kit, tanpa nilai mentah, tanpa sisa debug.
const directory = join(process.cwd(), 'resources/js/components/data-table');

const sources = readdirSync(directory)
    .filter((name) => /\.tsx?$/.test(name) && !name.includes('.test.'))
    .map((name) => ({
        name,
        text: readFileSync(join(directory, name), 'utf8'),
    }));

const FORBIDDEN: [string, RegExp][] = [
    ['<button native', /<button[\s>]/],
    ['<label native', /<label[\s>]/],
    ['<input native', /<input[\s>]/],
    ['<select native', /<select[\s>]/],
    ['style={{', /style=\{\{/],
    ['warna hex', /#[0-9a-fA-F]{3,8}\b/],
    ['text-white', /text-white/],
    // Dirangkai agar berkas ini lolos `AppearanceRemovedTest` (resources/js tidak boleh memuat "dark" + titik dua).
    ['kelas varian dark', new RegExp(`\\bdark${':'}`)],
    ['ukuran arbitrer px/rem', /\[[0-9.]+(px|rem)\]/],
    ['console.', /console\./],
    ['TODO', /TODO/],
    ['penanda eksperimen', /EXP-|R7b/],
    ['any', /:\s*any\b|<any>|as any\b/],
];

describe('berkas produksi data-table', () => {
    it('ada berkas yang dipindai', () => {
        expect(sources.length).toBeGreaterThan(0);
    });

    it.each(FORBIDDEN)('tanpa %s', (_label, pattern) => {
        const found = sources
            .filter(({ text }) => pattern.test(text))
            .map(({ name }) => name);

        expect(found).toEqual([]);
    });

    it('memakai komponen kit: ui/table, ui/button, ui/checkbox, ui/select, ui/pagination', () => {
        const all = sources.map(({ text }) => text).join('\n');

        for (const kit of [
            'table',
            'button',
            'checkbox',
            'select',
            'pagination',
        ]) {
            expect(all).toContain(`@/components/ui/${kit}`);
        }
        expect(all).toContain('@/components/search-field');
    });
});
