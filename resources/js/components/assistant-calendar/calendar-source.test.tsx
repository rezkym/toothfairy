import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Penjaga token kalender asisten (design/02-design-tokens.md §12 butir 6, 05-code-style-react.md §4.4): berkas kalender beserta
// subfoldernya (termasuk `panels/`) dan halaman dashboard asisten tanpa hex/`rgb(`, tanpa kelas varian gelap, tanpa nilai arbitrer
// `[…px]`/`[calc(…)]`, dan `style` hanya untuk variabel `--slot-*`. Test dan berkas pendukung test tidak dipindai.
const jsDir = join(process.cwd(), 'resources/js');
const calendarDir = join(jsDir, 'components/assistant-calendar');

const TEST_SUPPORT_FILES = [
    'calendar-fixtures.ts',
    'panels/panel-fixtures.ts',
    'panels/panel-harness.tsx',
];

const files = [
    ...readdirSync(calendarDir, { withFileTypes: true, recursive: true })
        .filter(
            (entry) =>
                entry.isFile() &&
                /\.tsx?$/.test(entry.name) &&
                !/\.test\.tsx?$/.test(entry.name),
        )
        .map((entry) => join(entry.parentPath, entry.name))
        .filter(
            (path) => !TEST_SUPPORT_FILES.includes(relative(calendarDir, path)),
        ),
    join(jsDir, 'pages/staff/assistant-dashboard.tsx'),
];

// Pola varian gelap dirakit dari potongan: Pest `AppearanceRemovedTest` (D-17) melarang teks literal tersebut di seluruh
// `resources/js`, termasuk berkas test ini. Penjagaan tetap setara dengan regex literal `\b<kata>:`.
const DARK_VARIANT = new RegExp(`\\b${['dar', 'k'].join('')}:`);

const read = (path: string): string => readFileSync(path, 'utf8');
const label = (path: string): string => path.replace(`${jsDir}/`, '');

// Satu-satunya `style` di luar `--slot-*`: nilainya baru ada saat drag, dihasilkan `@dnd-kit` (05-code-style-react.md §4.4).
// Teksnya dicocokkan persis dan hanya satu kemunculan di berkas itu yang dibuang, supaya `style` lain tetap gagal.
const DND_STYLE_EXCEPTION = {
    file: 'components/assistant-calendar/panels/session-reorder-list.tsx',
    text: 'style={{ transform: CSS.Transform.toString(transform), transition }}',
};

const readWithoutDndStyle = (path: string): string =>
    label(path) === DND_STYLE_EXCEPTION.file
        ? read(path).replace(DND_STYLE_EXCEPTION.text, '')
        : read(path);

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
        '%s: atribut style hanya dari slotStyle/axisStyle (variabel --slot-*; skala tetap D-314)',
        (_name, path) => {
            const source = readWithoutDndStyle(path);

            expect(source).not.toMatch(/style=\{\{/);

            for (const match of source.matchAll(/style=\{([^}]*)\}/g)) {
                expect(match[1]).toMatch(/^\s*(slotStyle|axisStyle)\(/);
            }
        },
    );

    it('pengecualian style @dnd-kit masih dipakai di berkasnya', () => {
        expect(read(join(jsDir, DND_STYLE_EXCEPTION.file))).toContain(
            DND_STYLE_EXCEPTION.text,
        );
    });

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
