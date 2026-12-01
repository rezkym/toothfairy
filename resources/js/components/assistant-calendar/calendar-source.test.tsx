import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Penjaga token kalender asisten (design/02 §12 butir 6, 06-code-style §C2, ATURAN-F1 §3): berkas milik worker K
// tanpa hex/`rgb(`, tanpa kelas varian gelap, tanpa nilai arbitrer `[…px]`/`[calc(…)]`, dan `style` hanya untuk variabel `--slot-*`.
const jsDir = join(process.cwd(), 'resources/js');
const calendarDir = join(jsDir, 'components/assistant-calendar');

const files = [
    ...readdirSync(calendarDir, { withFileTypes: true })
        .filter(
            (entry) =>
                entry.isFile() &&
                /\.tsx?$/.test(entry.name) &&
                !/\.test\.tsx?$/.test(entry.name) &&
                entry.name !== 'calendar-fixtures.ts',
        )
        .map((entry) => join(calendarDir, entry.name)),
    join(jsDir, 'pages/staff/assistant-dashboard.tsx'),
];

// Pola varian gelap dirakit dari potongan: Pest `AppearanceRemovedTest` (D-17) melarang teks literal tersebut di seluruh
// `resources/js`, termasuk berkas test ini. Penjagaan tetap setara dengan regex literal `\b<kata>:`.
const DARK_VARIANT = new RegExp(`\\b${['dar', 'k'].join('')}:`);

const read = (path: string): string => readFileSync(path, 'utf8');
const label = (path: string): string => path.replace(`${jsDir}/`, '');

describe('berkas kalender asisten: token saja', () => {
    it('ada berkas yang dipindai', () => {
        expect(files.length).toBeGreaterThan(10);
    });

    it.each(files.map((path) => [label(path), path]))(
        '%s: tanpa hex, rgb(), hsl(), oklch()',
        (_name, path) => {
            expect(
                read(path).match(
                    /#[0-9a-fA-F]{3,8}\b|\b(?:rgb|rgba|hsl|hsla|oklch|oklab)\(/g,
                ) ?? [],
            ).toEqual([]);
        },
    );

    it.each(files.map((path) => [label(path), path]))(
        '%s: tanpa kelas varian gelap dan tanpa nilai arbitrer [..]',
        (_name, path) => {
            const source = read(path);

            expect(source).not.toMatch(DARK_VARIANT);
            // Kelas arbitrer seperti `w-[260px]` / `top-[calc(…)]` / `bg-[#fff]`; sintaks variabel `top-(--slot-top)` boleh.
            // Selektor varian `data-[state=on]:` / `aria-[…]:` bukan nilai arbitrer.
            const withoutVariants = source.replace(
                /\b(?:data|aria)-\[[^\]]*\]/g,
                '',
            );

            expect(withoutVariants.match(/[\w-]+-\[[^\]\s]+\]/g) ?? []).toEqual(
                [],
            );
        },
    );

    it.each(files.map((path) => [label(path), path]))(
        '%s: atribut style hanya dari slotStyle/axisStyle/hourHeightStyle (variabel --slot-*)',
        (_name, path) => {
            const source = read(path);

            expect(source).not.toMatch(/style=\{\{/);

            for (const match of source.matchAll(/style=\{([^}]*)\}/g)) {
                expect(match[1]).toMatch(
                    /^\s*(slotStyle|axisStyle|hourHeightStyle)\(/,
                );
            }
        },
    );

    it('variabel --slot-* hanya ditulis di calendar-geometry.ts (satu pintu)', () => {
        const writers = files.filter((path) =>
            /['"]--slot-(top|height)['"]/.test(read(path)),
        );

        expect(writers.map(label)).toEqual([
            'components/assistant-calendar/calendar-geometry.ts',
        ]);
    });

    it('stub panel sementara sudah dihapus; halaman memakai CalendarPanels milik P (putaran 2)', () => {
        expect(existsSync(join(calendarDir, 'calendar-panels-stub.tsx'))).toBe(
            false,
        );
        expect(
            read(join(jsDir, 'pages/staff/assistant-dashboard.tsx')),
        ).toContain(
            "from '@/components/assistant-calendar/panels/calendar-panels'",
        );
    });
});
