import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-761 dan D-765 (isian tanggal dan jam formulir), design/04-components/01-buttons-forms.md §9. Memindai seluruh sumber `resources/js`
// (bukan test): tanggal memakai `DateField`, jam memakai `TimeInput`; isian asli browser tidak boleh ditulis langsung di halaman atau komponen.
const jsDir = join(process.cwd(), 'resources/js');

// Satu-satunya tempat yang boleh memuat jenis isian asli: komponen bersama itu sendiri.
const NATIVE_INPUT_OWNERS = [
    'components/date-field.tsx',
    'components/time-input.tsx',
];

// Kalender `ui/calendar` hanya boleh dipakai pembungkus kalender bersama dan judul tanggal kalender asisten.
const CALENDAR_IMPORTERS = [
    'components/single-date-calendar.tsx',
    'components/date-range-filter.tsx',
    'components/assistant-calendar/calendar-date-title.tsx',
];

const NATIVE_TYPE = /\btype\s*[=:]\s*\{?\s*['"](date|datetime-local|time)['"]/;
const CALENDAR_IMPORT = /from\s+['"][^'"]*\/ui\/calendar['"]/;

const walk = (dir: string): string[] =>
    readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory() ? walk(path) : [path];
    });

const isSource = (path: string): boolean =>
    /\.tsx?$/.test(path) && !/\.test\.tsx?$/.test(path);

const sources = walk(jsDir)
    .filter(isSource)
    .map((path) => ({
        file: relative(jsDir, path),
        lines: readFileSync(path, 'utf8').split('\n'),
    }));

function findings(pattern: RegExp, allowed: string[]): string[] {
    return sources
        .filter(({ file }) => !allowed.includes(file))
        .flatMap(({ file, lines }) =>
            lines.flatMap((line, index) =>
                pattern.test(line)
                    ? [`${file}:${index + 1}  ${line.trim()}`]
                    : [],
            ),
        );
}

describe('isian tanggal dan jam bersama (PK-65b, D-761, D-765)', () => {
    it('tidak ada type="date", "datetime-local", atau "time" di luar date-field.tsx dan time-input.tsx', () => {
        expect(findings(NATIVE_TYPE, NATIVE_INPUT_OWNERS)).toEqual([]);
    });

    it('ui/calendar hanya diimpor tiga berkas yang diizinkan', () => {
        const importers = sources
            .filter(({ lines }) =>
                lines.some((line) => CALENDAR_IMPORT.test(line)),
            )
            .map(({ file }) => file)
            .sort((a, b) => a.localeCompare(b));

        expect(importers).toEqual(
            [...CALENDAR_IMPORTERS].sort((a, b) => a.localeCompare(b)),
        );
    });

    it('pemindai memang melihat berkas sumber (bukan daftar kosong) dan berkas pemilik isian asli', () => {
        const files = sources.map(({ file }) => file);

        expect(files.length).toBeGreaterThan(200);
        expect(files).toEqual(expect.arrayContaining(NATIVE_INPUT_OWNERS));
        expect(files).toEqual(expect.arrayContaining(CALENDAR_IMPORTERS));
    });
});
