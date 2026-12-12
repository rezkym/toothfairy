import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-252 dan D-255 (kit dan tabel bersama dipakai semestinya), design/04-components/02-cards-alerts-badges.md §1 dan design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, 05-code-style-react.md §4.5 dan §4.3,
// m12-fase-3.md MT-T12.7b-01. Memindai berkas milik jalur F2a (area admin; `lib/kit-adoption-jalur-a.test.tsx` adalah
// padanan untuk jalur A).
const jsDir = join(process.cwd(), 'resources/js');

const OWNED_DIRECTORIES = [
    'pages/admin',
    'components/admin',
    'components/doctors',
    'components/branches',
];

// Bingkai gambar kode QR (bukan kartu): `<img>` berbingkai agar QR terbaca di atas latar kartu.
const QR_FRAME_FILES = ['components/admin/whatsapp-status-card.tsx'];

// Warna kondisi gigi berasal dari data klinik, diteruskan lewat variabel CSS `--condition-color` [D-228].
const INLINE_STYLE_FILES = ['components/admin/tooth-condition-color.tsx'];

const walk = (dir: string): string[] =>
    readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory() ? walk(path) : [path];
    });

const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

const files = OWNED_DIRECTORIES.flatMap((dir) => walk(join(jsDir, dir)))
    .filter((path) => /\.tsx?$/.test(path) && !/\.test\.tsx?$/.test(path))
    .map((path) => ({
        name: relative(jsDir, path),
        code: stripComments(readFileSync(path, 'utf8')),
    }));

const classLiterals = (code: string): string[] =>
    [...code.matchAll(/(['"`])((?:(?!\1)[^\\\n]|\\.)*)\1/g)].map(
        (match) => match[2],
    );

const filesWhere = (test: (code: string, name: string) => boolean): string[] =>
    files.filter(({ code, name }) => test(code, name)).map(({ name }) => name);

describe('Kit dan tabel bersama dipakai semestinya pada berkas jalur F2a (D-252, D-255)', () => {
    it('memindai berkas milik jalur F2a (penjaga agar daftar tidak kosong)', () => {
        expect(files.length).toBeGreaterThan(30);
    });

    it('tidak ada <label> dan <button> native: pakai Label dan Button kit', () => {
        expect(filesWhere((code) => /<(label|button)[\s>]/.test(code))).toEqual(
            [],
        );
    });

    it('tidak ada <table>/<th>/<td> native dan tidak ada salinan konstanta CELL/HEAD/ROW/FOCUS_RING: pakai ui/table', () => {
        expect(
            filesWhere(
                (code) =>
                    /<(table|thead|tbody|tr|th|td)[\s>]/.test(code) ||
                    /\bconst (CELL|HEAD|ROW|FOCUS_RING)\b/.test(code),
            ),
        ).toEqual([]);
    });

    it('tidak ada kartu manual: kelas rounded-2xl berpadding p-* pada satu bingkai harus <Card> tanpa timpaan yang sama dengan bawaan', () => {
        const manual = filesWhere(
            (code, name) =>
                !QR_FRAME_FILES.includes(name) &&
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

    it('tidak ada warna mentah (text-white, neutral-*), rounded-xl di luar token, dan hex pada kelas', () => {
        expect(
            filesWhere((code) =>
                classLiterals(code).some(
                    (literal) =>
                        /(?<![\w-])text-white\b|neutral-\d/.test(literal) ||
                        /(?<![\w-])\[#[0-9a-fA-F]{3,8}\]/.test(literal) ||
                        literal.split(/\s+/).includes('rounded-xl'),
                ),
            ),
        ).toEqual([]);
    });

    it('tidak ada style={{ selain warna data kondisi gigi [D-228], console., dan penanda eksperimen', () => {
        expect(
            filesWhere(
                (code, name) =>
                    (!INLINE_STYLE_FILES.includes(name) &&
                        /style=\{\{/.test(code)) ||
                    /console\.|EXP-|TODO/.test(code),
            ),
        ).toEqual([]);
    });
});
