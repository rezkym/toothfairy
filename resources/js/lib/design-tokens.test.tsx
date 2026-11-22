import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-252 (tema UI eksperimen menggantikan aturan warna lama), DESIGN.md,
// design/02-design-tokens.md §12, 06-code-style.md §C6.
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
