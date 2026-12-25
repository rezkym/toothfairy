import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-252 (tema UI eksperimen menggantikan aturan warna lama), DESIGN.md,
// design/02-design-tokens.md §12, 05-code-style-react.md §4.3.
const cssDir = join(process.cwd(), 'resources/css');
const jsDir = join(process.cwd(), 'resources/js');

// Berkas yang belum ada dibaca sebagai teks kosong agar tiap harapan gagal dengan pesannya sendiri.
const readCss = (name: string): string => {
    const path = join(cssDir, name);

    return existsSync(path) ? readFileSync(path, 'utf8') : '';
};

const appCss = readCss('app.css');
const odontogramCss = readCss('odontogram.css');

// Teks di dalam tanda kutip dipertahankan (mis. glob `views/*.blade.php` pada `@source`).
const stripComments = (css: string): string =>
    css.replace(
        /("[^"]*"|'[^']*')|\/\*[\s\S]*?\*\//g,
        (_match, quoted?: string) => quoted ?? '',
    );

// Hapus blok definisi token (`@theme {}` dan `:root {}`) pada tingkat paling luar.
const stripTokenBlocks = (css: string): string => {
    let rest = '';
    let header = '';
    let depth = 0;
    let skipping = false;

    for (const char of stripComments(css)) {
        if (depth === 0 && char === ';') {
            rest += `${header};`;
            header = '';
        } else if (depth === 0 && char !== '{') {
            header += char;
        } else if (char === '{') {
            if (depth === 0) {
                skipping = /^\s*(@theme|:root)\s*$/.test(header);
                rest += skipping ? '' : `${header}{`;
            } else if (!skipping) {
                rest += char;
            }
            depth += 1;
        } else {
            depth -= char === '}' ? 1 : 0;
            if (!skipping) {
                rest += char;
            }
            if (depth === 0) {
                header = '';
                skipping = false;
            }
        }
    }

    return rest;
};

const colorLiteral =
    /#[0-9a-fA-F]{3,8}\b|\b(?:rgb|rgba|hsl|hsla|oklch|oklab|lch|lab)\(/g;

const sourceFiles = (dir: string): string[] =>
    readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);

        if (entry.isDirectory()) {
            return ['actions', 'routes', 'wayfinder'].includes(entry.name)
                ? []
                : sourceFiles(path);
        }

        return /\.tsx?$/.test(entry.name) && !/\.test\.tsx?$/.test(entry.name)
            ? [path]
            : [];
    });

// Variabel CSS yang berasal dari pustaka atau dipasang lewat atribut `style` secara sengaja.
const externalVariables = [
    /^--spacing$/,
    /^--sidebar-width(-icon)?$/,
    /^--radix-/,
    /^--tw-/,
    /^--condition-color$/,
    // Variabel hasil hitung kalender asisten, dipasang lewat `style` (05-code-style-react.md §4.4, D-310 butir 10; D-312 U6).
    /^--slot-/,
];

const definedVariables = (css: string): string[] =>
    [...stripComments(css).matchAll(/(--[a-z0-9-]+)\s*:/g)].map(
        (match) => match[1],
    );

const rootTokens = (css: string): Map<string, string> => {
    const tokens = new Map<string, string>();

    for (const block of stripComments(css).matchAll(/:root\s*\{([^}]*)\}/g)) {
        for (const declaration of block[1].matchAll(
            /(--[a-z0-9-]+)\s*:\s*([^;]+);/g,
        )) {
            tokens.set(declaration[1], declaration[2].trim().toLowerCase());
        }
    }

    return tokens;
};

describe('D-252: token tema dan CSS odontogram terpisah', () => {
    it('app.css mengimpor odontogram.css', () => {
        expect(appCss).toMatch(/@import\s+['"]\.\/odontogram\.css['"]\s*;/);
    });

    it('token tema baru ada: warna, radius, sidebar, bayangan, kaca, gradien', () => {
        const tokens = rootTokens(appCss);

        expect(tokens.get('--background')).toBe('#dbe2da');
        expect(tokens.get('--primary')).toBe('#c94500');
        expect(tokens.get('--radius')).toBe('12px');
        expect(appCss).toMatch(/--radius-checkbox:\s*4px;/);
        expect(tokens.get('--sidebar')).toBe('transparent');

        for (const name of [
            '--app-gradient',
            '--primary-gradient',
            '--glass',
            '--glass-hover',
            '--glass-border',
        ]) {
            expect(tokens.has(name), name).toBe(true);
        }

        for (const name of ['sheet', 'soft', 'tab', 'glass', 'primary']) {
            expect(appCss, `--shadow-${name}`).toContain(`--shadow-${name}:`);
        }

        for (const name of ['bg-app', 'bg-primary-gradient', 'bg-tab-strip']) {
            expect(appCss, name).toContain(`@utility ${name}`);
        }
    });

    it('token lama teal/mint yang tidak lagi dirujuk sudah dihapus', () => {
        const defined = definedVariables(appCss);

        expect(defined).not.toContain('--brand-teal');
        expect(defined).not.toContain('--brand-mint');
    });

    it('satu nama token per nilai: tidak ada dua token :root berisi nilai yang sama', () => {
        const byValue = new Map<string, string[]>();

        for (const [name, value] of rootTokens(appCss)) {
            if (!value.includes('var(')) {
                byValue.set(value, [...(byValue.get(value) ?? []), name]);
            }
        }

        const duplicates = [...byValue.entries()].filter(
            ([, names]) => names.length > 1,
        );

        expect(duplicates).toEqual([]);
    });

    it.each([
        ['app.css', appCss],
        ['odontogram.css', odontogramCss],
    ])(
        '%s: nilai warna mentah hanya di dalam blok definisi token',
        (_name, css) => {
            expect(stripTokenBlocks(css).match(colorLiteral) ?? []).toEqual([]);
        },
    );

    it('odontogram.css memuat seluruh token --odo-* dan kelas odo-*; app.css tidak', () => {
        expect(definedVariables(odontogramCss)).toContain('--odo-mm');
        expect(odontogramCss).toMatch(/\.odo-arch\b/);
        expect(appCss).not.toMatch(/--odo-/);
        expect(appCss).not.toMatch(/\.odo-/);
    });

    it('setiap var(--x) yang dipakai di resources/js terdefinisi di CSS', () => {
        const defined = new Set([
            ...definedVariables(appCss),
            ...definedVariables(odontogramCss),
        ]);
        const missing = new Set<string>();

        for (const file of sourceFiles(jsDir)) {
            const source = readFileSync(file, 'utf8');

            for (const match of source.matchAll(/var\(\s*(--[a-z0-9-]+)/g)) {
                const name = match[1];

                if (
                    !defined.has(name) &&
                    !externalVariables.some((pattern) => pattern.test(name))
                ) {
                    missing.add(`${name} (${file})`);
                }
            }
        }

        expect([...missing]).toEqual([]);
    });
});

// Sumber: design/02-design-tokens.md §4 (`--now-line`), §3 (`text-primary-active`), design/02-design-tokens-ukuran.md §7.4 (geometri), §7.5 (gerak panel), design/02-design-tokens.md §8
// (`--unavailable-pattern`), design/02-design-tokens.md §12 butir 6; D-306, D-310 butir 3, 9, 10; D-312 U4. Pemilik token: worker K (R0 S2).
describe('D-306/D-310/D-312: token kalender sesi asisten', () => {
    const tokens = rootTokens(appCss);

    it('--now-line adalah alias --tab-active (bukan hex baru) dan terdaftar sebagai warna Tailwind', () => {
        expect(tokens.get('--now-line')).toBe('var(--tab-active)');
        expect(appCss).toMatch(/--color-now-line:\s*var\(--now-line\)/);
    });

    it('--color-primary-active terdaftar agar kelas text-primary-active ada (jam pada judul blok sesi)', () => {
        expect(appCss).toMatch(
            /--color-primary-active:\s*var\(--primary-active\)/,
        );
    });

    it('geometri: tinggi satu jam 80px tetap (spacing 20, D-314) dan gerak panel 300ms dengan kurva keluar-lembut', () => {
        expect(tokens.get('--calendar-hour-height')).toBe('--spacing(20)');
        expect(tokens.get('--motion-panel-duration')).toBe('300ms');
        expect(tokens.get('--motion-panel-ease')).toBe(
            'cubic-bezier(0.22, 1, 0.36, 1)',
        );
    });

    it('--calendar-label-value-columns: kolom selebar label lalu kolom isi yang boleh menyusut (D-1090)', () => {
        expect(tokens.get('--calendar-label-value-columns')).toBe(
            'auto minmax(0, 1fr)',
        );
    });

    it('--motion-step-duration 150ms = setengah durasi panel (keputusan orchestrator P-#4): fade keluar + masuk = 300ms', () => {
        expect(tokens.get('--motion-step-duration')).toBe('150ms');
        expect(
            Number.parseInt(tokens.get('--motion-step-duration') ?? '', 10) * 2,
        ).toBe(
            Number.parseInt(tokens.get('--motion-panel-duration') ?? '', 10),
        );
    });

    it('--unavailable-pattern hanya memakai variabel token yang ada (garis --border 1px tiap 12px, D-318) dan kelas bg-unavailable ada', () => {
        const pattern = tokens.get('--unavailable-pattern') ?? '';

        expect(pattern).toContain('repeating-linear-gradient(');
        expect(pattern).toContain('135deg');
        expect(pattern).toContain('var(--border) 0 1px');
        expect(pattern).toContain('var(--muted) 1px 12px');
        expect(pattern).not.toContain('--table-border');
        expect(pattern).not.toMatch(colorLiteral);
        expect(appCss).toContain('@utility bg-unavailable');
    });

    it('gerak stepper v2 (D-320): crossfade 200ms dan pengisian garis 300ms (alias --motion-panel-duration, satu nama per nilai), tanpa literal warna', () => {
        expect(tokens.get('--motion-stepper-duration')).toBe('200ms');
        expect(tokens.get('--motion-stepper-fill')).toBe(
            'var(--motion-panel-duration)',
        );
        expect(tokens.get('--motion-panel-duration')).toBe('300ms');
        expect(tokens.get('--motion-stepper-duration')).not.toMatch(
            colorLiteral,
        );
        expect(tokens.get('--motion-stepper-fill')).not.toMatch(colorLiteral);
    });

    it('gerak drag (D-316, putaran 2): --motion-drop-duration = alias --motion-stepper-duration (200ms)', () => {
        expect(tokens.get('--motion-drop-duration')).toBe(
            'var(--motion-stepper-duration)',
        );
        expect(tokens.get('--motion-stepper-duration')).toBe('200ms');
    });
});

// Angka kontras di design/02-design-tokens.md §3, §4, §8 dan domains/08-assistant-calendar/ui-calendar-grid.md §3.1–§3.4 (rumus WCAG 2.1, 2 desimal) untuk pasangan yang
// semua nilainya hex di `:root`; pasangan dengan token oklch (status `-soft`) dibuktikan `DesignTokenTest` di browser.
describe('D-312: kontras pasangan warna kalender sesuai angka dokumen', () => {
    const tokens = rootTokens(appCss);

    const resolve = (name: string): string => {
        let value = tokens.get(name) ?? '';

        for (let depth = 0; depth < 5; depth += 1) {
            const match = /^var\((--[a-z0-9-]+)\)$/.exec(value);

            if (match === null) {
                break;
            }

            value = tokens.get(match[1]) ?? '';
        }

        return value === 'oklch(1 0 0)' ? '#ffffff' : value;
    };

    const channel = (hex: string, start: number): number => {
        const value = parseInt(hex.slice(start, start + 2), 16) / 255;

        return value <= 0.03928
            ? value / 12.92
            : ((value + 0.055) / 1.055) ** 2.4;
    };

    const luminance = (hex: string): number =>
        0.2126 * channel(hex, 1) +
        0.7152 * channel(hex, 3) +
        0.0722 * channel(hex, 5);

    const ratio = (foreground: string, background: string): number => {
        const [light, dark] = [
            luminance(resolve(foreground)),
            luminance(resolve(background)),
        ].sort((a, b) => b - a);

        return Math.round(((light + 0.05) / (dark + 0.05)) * 100) / 100;
    };

    it.each([
        ['--primary-active', '--primary-soft', 6.58],
        ['--foreground', '--primary-soft', 15.27],
        ['--muted-foreground', '--primary-soft', 6.66],
        ['--primary-active', '--white', 7.33],
        ['--now-line', '--white', 15.79],
        ['--now-line', '--muted', 14.73],
        ['--now-line', '--primary-soft', 14.18],
        ['--muted-foreground', '--muted', 6.91],
        ['--white', '--now-line', 15.79],
    ])('%s di atas %s = %f', (foreground, background, expected) => {
        expect(ratio(foreground, background)).toBe(expected);
    });

    it('semua pasangan teks kalender memenuhi ≥4.5:1', () => {
        for (const [foreground, background] of [
            ['--primary-active', '--primary-soft'],
            ['--foreground', '--primary-soft'],
            ['--muted-foreground', '--primary-soft'],
            ['--muted-foreground', '--muted'],
            ['--white', '--now-line'],
        ]) {
            expect(
                ratio(foreground, background),
                `${foreground}/${background}`,
            ).toBeGreaterThanOrEqual(4.5);
        }
    });
});
