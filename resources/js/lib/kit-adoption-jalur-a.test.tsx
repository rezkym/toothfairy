import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-252 (kit dipakai semestinya), design/04-components/02-cards-alerts-badges.md §1 (Card), 05-code-style-react.md §4.5 dan §4.3,
// m12-fase-3.md MT-T12.1-03. Memindai berkas milik jalur A (tabel "Kepemilikan berkas").
const jsDir = join(process.cwd(), 'resources/js');

const OWNED_DIRECTORIES = [
    'components/appointments',
    'components/booking',
    'components/visits',
    'components/dashboard',
    'components/notifications',
    'components/onboarding',
    'components/consents',
    'components/live',
    'components/password-reset',
    'components/users',
    'layouts',
    'pages/auth',
    'pages/settings',
    'pages/public',
    'pages/errors',
    'pages/patient/booking',
    'pages/patient/appointments',
    'pages/patient/family-members',
    'pages/staff/walk-in',
    'pages/staff/onboarding',
];

const OWNED_FILES = [
    'pages/dashboard.tsx',
    'pages/patient/dashboard.tsx',
    'pages/staff/dashboard.tsx',
];

const OWNED_COMPONENT_PREFIXES = [
    'app-',
    'nav-',
    'user-',
    'text-link',
    'password-input',
    'error-frame',
    'input-error',
    'breadcrumbs',
    'form-sheet',
];

// Tidak ada padanan kit: tombol pilihan `role="radio"` (domains/04-booking/ui.md §3.1).
const RADIO_TILE_FILES = [
    'components/booking/date-strip.tsx',
    'components/booking/doctor-chip.tsx',
    'components/booking/session-card.tsx',
];

// Ubin pilihan interaktif (bukan kartu): bingkainya berubah menurut pilihan.
const TILE_FILES = [
    'components/booking/date-strip.tsx',
    'components/booking/session-card.tsx',
];

const walk = (dir: string): string[] =>
    readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory() ? walk(path) : [path];
    });

const isSource = (path: string): boolean =>
    /\.tsx?$/.test(path) && !/\.test\.tsx?$/.test(path);

const ownedFiles = (): string[] => {
    const topLevel = readdirSync(join(jsDir, 'components'))
        .filter((name) =>
            OWNED_COMPONENT_PREFIXES.some((prefix) => name.startsWith(prefix)),
        )
        .map((name) => join(jsDir, 'components', name))
        .filter((path) => statSync(path).isFile());
    const inDirectories = OWNED_DIRECTORIES.flatMap((dir) =>
        walk(join(jsDir, dir)),
    ).filter((path) => !/\/appointments\/approval-/.test(path));

    return [
        ...topLevel,
        ...inDirectories,
        ...OWNED_FILES.map((file) => join(jsDir, file)),
    ].filter(isSource);
};

const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

const files = ownedFiles().map((path) => ({
    name: relative(jsDir, path),
    code: stripComments(readFileSync(path, 'utf8')),
}));

const classLiterals = (code: string): string[] =>
    [...code.matchAll(/(['"`])((?:(?!\1)[^\\\n]|\\.)*)\1/g)].map(
        (match) => match[2],
    );

const filesWhere = (test: (code: string, name: string) => boolean): string[] =>
    files.filter(({ code, name }) => test(code, name)).map(({ name }) => name);

describe('Kit dipakai semestinya pada berkas jalur A (D-252, MT-T12.1-03)', () => {
    it('memindai berkas milik jalur A (penjaga agar daftar tidak kosong)', () => {
        expect(files.length).toBeGreaterThan(50);
    });

    it('tidak ada <label> native: pakai Label kit (design/04-components/01-buttons-forms.md §3)', () => {
        expect(filesWhere((code) => /<label[\s>]/.test(code))).toEqual([]);
    });

    it('tidak ada <button> native kecuali tombol pilihan role="radio" tanpa padanan kit', () => {
        const native = filesWhere((code) => /<button[\s>]/.test(code));

        expect(native.sort()).toEqual([...RADIO_TILE_FILES].sort());
    });

    it('tidak ada kartu manual: kelas rounded-2xl berpadding p-* pada satu bingkai harus <Card>', () => {
        const manual = filesWhere(
            (code, name) =>
                !TILE_FILES.includes(name) &&
                classLiterals(code).some((literal) => {
                    const tokens = literal.split(/\s+/);

                    return (
                        tokens.includes('rounded-2xl') &&
                        tokens.some((token) => /^(md:)?p-\d$/.test(token))
                    );
                }),
        );

        expect(manual).toEqual([]);
    });

    it('tidak ada warna mentah: text-white dan palet neutral-* (design/02-design-tokens.md §12; 05-code-style-react.md §4.3)', () => {
        const raw = [
            ...filesWhere((code) =>
                /(?<![\w-])text-white\b|neutral-\d/.test(code),
            ),
            ...[
                'components/ui/button.tsx',
                'components/ui/badge.tsx',
                'components/app-logo.tsx',
                'components/text-link.tsx',
            ].filter((name) =>
                /(?<![\w-])text-white\b|neutral-\d/.test(
                    stripComments(readFileSync(join(jsDir, name), 'utf8')),
                ),
            ),
        ];

        expect([...new Set(raw)]).toEqual([]);
    });

    it('tidak ada rounded-xl di luar token radius (pakai rounded-lg = --radius)', () => {
        expect(
            filesWhere((code) =>
                classLiterals(code).some((literal) =>
                    literal.split(/\s+/).includes('rounded-xl'),
                ),
            ),
        ).toEqual([]);
    });
});
