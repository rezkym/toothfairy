import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-265 (token + komponen kit), 05-code-style.md §6, 05-code-style-react.md §4.2 dan §4.3, 05-code-style.md §7.3, D-303 (R1 #6). Memindai berkas produksi
// `components/data-table` (bukan test) dan berkas bar atas bersama di luarnya (kolom cari, pemilih tanggal, kalender,
// popover): tanpa elemen native yang punya padanan kit, tanpa nilai mentah, tanpa sisa debug.
const root = join(process.cwd(), 'resources/js');
const directory = join(root, 'components/data-table');

const sources = readdirSync(directory)
    .filter((name) => /\.tsx?$/.test(name) && !name.includes('.test.'))
    .map((name) => ({
        name,
        text: readFileSync(join(directory, name), 'utf8'),
    }));

// Berkas bar atas bersama yang hidup di luar folder `data-table`. Sintaks properti arbitrer yang nilainya dari skala
// spacing (`[--cell-size:--spacing(11)]` di `ui/calendar.tsx`, design/02-design-tokens-ukuran.md §7.2) tidak berunit mentah sehingga lolos.
const SHARED_FILES = [
    'components/search-field.tsx',
    'components/date-range-filter.tsx',
    'components/date-picker-filter.tsx',
    'components/date-filter-popover.tsx',
    'components/ui/calendar.tsx',
    'components/ui/popover.tsx',
];

const guarded = [
    ...sources,
    ...SHARED_FILES.map((name) => ({
        name,
        text: readFileSync(join(root, name), 'utf8'),
    })),
];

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
    // `max-w-[calc(100vw-2rem)]` (R1 #4): ukuran mentah di dalam kurung siku, juga di dalam `calc(...)`.
    [
        'ukuran arbitrer calc/vw/vh',
        /\[[^\]\s]*(calc\(|[0-9.](vw|vh|dvh|svh)\b)[^\]\s]*\]/,
    ],
    ['warna rgb/hsl/oklch', /\b(rgb|rgba|hsl|hsla|oklch)\(/],
    ['console.', /console\./],
    ['TODO', /TODO/],
    ['penanda eksperimen', /EXP-|R7b/],
    ['any', /:\s*any\b|<any>|as any\b/],
];

describe('berkas produksi data-table', () => {
    it('ada berkas yang dipindai', () => {
        expect(sources.length).toBeGreaterThan(0);
        expect(guarded.map(({ name }) => name)).toEqual(
            expect.arrayContaining(SHARED_FILES),
        );
    });

    it.each(FORBIDDEN)('tanpa %s', (_label, pattern) => {
        const found = guarded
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
