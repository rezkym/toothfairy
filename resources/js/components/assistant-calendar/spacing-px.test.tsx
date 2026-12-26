import { describe, expect, it } from 'vite-plus/test';

import { readFileSync } from 'node:fs';
import {
    spacingPx,
    rootFontScale,
} from '@/components/assistant-calendar/spacing-px';

// Harapan: design/02-design-tokens-ukuran.md §7.4 (ukuran unsur sesi dan skala tetap; D-1092). Perapian tanpa ubah
// perilaku (06-testing.md §Refaktor tanpa perubahan perilaku): angka di tabel adalah ukuran sebelum perapian, ditulis
// apa adanya dan tidak dihitung dari fungsi yang diuji.

const DIRECTORY = 'resources/js/components/assistant-calendar';

type Derived = number | Record<string, number>;

/** Nilai px sebuah konstanta, dibaca dari teks sumber; `null` bila tidak ditulis dengan `spacingPx(langkah)`. */
function derivedPx(file: string, name: string): Derived | null {
    const source = readFileSync(`${DIRECTORY}/${file}`, 'utf8');
    const value = new RegExp(
        `const ${name} = (spacingPx\\([\\d.]+\\)|\\{[^}]*\\})`,
    ).exec(source)?.[1];

    if (value === undefined) {
        return null;
    }

    const single = /^spacingPx\(([\d.]+)\)$/.exec(value);

    if (single !== null) {
        return spacingPx(Number(single[1]));
    }

    const entries = [...value.matchAll(/(\w+): spacingPx\(([\d.]+)\)/g)].map(
        ([, key, steps]) => [key, spacingPx(Number(steps))] as const,
    );

    return entries.length === 0 ? null : Object.fromEntries(entries);
}

describe('spacingPx: langkah Tailwind → px', () => {
    it.each([
        [20, 80],
        [1, 4],
        [0, 0],
        [0.5, 2],
    ])('%d langkah = %d px', (steps, px) => {
        expect(spacingPx(steps)).toBe(px);
    });

    it('dasarnya sama dengan token `--spacing` Tailwind dan tidak ditimpa aplikasi', () => {
        const theme = readFileSync(
            'node_modules/tailwindcss/theme.css',
            'utf8',
        );
        const app = readFileSync('resources/css/app.css', 'utf8');

        expect(theme).toMatch(/--spacing:\s*0\.25rem;/);
        expect(app).not.toMatch(/--spacing(-\*)?\s*:/);
        expect(spacingPx(1)).toBe(0.25 * 16);
    });
});

describe('konstanta px kalender dihitung dari langkah, nilainya tetap', () => {
    it.each<[string, string, Derived]>([
        ['calendar-geometry.ts', 'CALENDAR_HOUR_PX', 80],
        ['calendar-geometry.ts', 'HOUR_LABEL_OFFSET_PX', 4],
        ['calendar-geometry.ts', 'HOUR_LABEL_HEIGHT_PX', 16],
        ['calendar-geometry.ts', 'NOW_BUBBLE_HALF_PX', 8],
        ['calendar-geometry.ts', 'HEAD_PX', 16],
        ['calendar-geometry.ts', 'PADDING_PX', 8],
        ['calendar-geometry.ts', 'GAP_PX', 4],
        ['calendar-geometry.ts', 'BOX_PX', { desktop: 32, phone: 44 }],
        ['calendar-geometry.ts', 'MORE_PX', { desktop: 16, phone: 44 }],
        ['calendar-geometry.ts', 'SLOT_PX', { desktop: 24, phone: 44 }],
        ['calendar-geometry.ts', 'SUMMARY_PX', 40],
        ['calendar-geometry.ts', 'NAME_MIN_PX', 48],
        ['calendar-geometry.ts', 'BAND_PADDING_PX', 4],
        ['calendar-geometry.ts', 'CHIP_PADDING_PX', 8],
        ['calendar-geometry.ts', 'CHIP_MIN_PX', { desktop: 24, phone: 44 }],
        ['calendar-geometry.ts', 'DELAY_ICON_PX', 12],
        ['calendar-grid-fit.ts', 'MIN_COLUMN_PX', { day: 256, week: 144 }],
        ['calendar-grid-fit.ts', 'TINY_BOX_PX', 120],
        ['session-walk-in-reason.tsx', 'REASON_ROOM_PX', 20],
    ])('%s: %s = %o', (file, name, px) => {
        expect(derivedPx(file, name), name).toEqual(px);
    });
});

it.each([
    ['16px', 1],
    ['20px', 1.25],
    ['', 1],
    ['0px', 1],
    ['-2px', 1],
    ['abc', 1],
    ['Infinity', 1],
])('D-1161: huruf dasar "%s" menghasilkan skala %s', (fontSize, scale) => {
    expect(rootFontScale(fontSize)).toBe(scale);
});
