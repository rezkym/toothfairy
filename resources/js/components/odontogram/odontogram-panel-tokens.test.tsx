import { readdirSync, readFileSync } from 'node:fs';

import { describe, expect, it } from 'vite-plus/test';

import { cn } from '@/lib/utils';

const css = readFileSync('resources/css/odontogram.css', 'utf8');

/** Nilai token CSS `--nama: nilai;` di `odontogram.css` (spasi berlebih dirapatkan). */
function cssToken(name: string): string {
    const match = new RegExp(`${name}:\\s*([^;]+);`).exec(css);

    if (match === null) {
        throw new Error(`Token ${name} tidak ada di odontogram.css`);
    }

    return match[1].replace(/\s+/g, ' ').trim();
}

function source(file: string): string {
    return readFileSync(`resources/js/components/odontogram/${file}`, 'utf8');
}

/**
 * Nilai-nilai ini diambil dari panel eksperimen yang disetujui user (D-252, D-253); ukuran tampilan tidak boleh berubah
 * ketika angka mentah dipindah ke token.
 */
describe('token ukuran panel odontogram (D-252, 05-code-style-react.md §4.3)', () => {
    it.each([
        ['--odo-text-title-lg', '28px'],
        ['--odo-text-title-md', '22px'],
        ['--odo-sheet-tooth-mm', '5px'],
        ['--odo-shared-columns', '21.25rem minmax(0, 1fr)'],
        [
            '--odo-probe-cell-height',
            'clamp(28rem, calc(100svh - 14rem), 36rem)',
        ],
        ['--odo-probe-sheet-max-height', 'calc(100svh - 4.5rem)'],
        ['--odo-detail-columns', '3.5rem minmax(0, 1fr) minmax(17rem, 20rem)'],
        ['--odo-detail-sticky-top', '4.75rem'],
        ['--odo-legend-columns', 'repeat(auto-fill, minmax(15rem, 1fr))'],
        ['--odo-measured-sample-shadow', 'inset 0 -2px 0 var(--info-solid)'],
    ])('%s bernilai %s', (token, value) => {
        expect(cssToken(token)).toBe(value);
    });
});

describe('berkas panel tanpa ukuran mentah di kelas (05-code-style-react.md §4.3)', () => {
    const files = [
        'tooth-inspector.tsx',
        'probing-header.tsx',
        'periodontal-probing-panel.tsx',
        'odontogram-canvas.tsx',
        'tooth-detail.tsx',
        'tooth-detail-header.tsx',
        'odontogram-legend.tsx',
        'probing-site-card.tsx',
    ];

    it.each(files)(
        '%s tidak memuat angka px/rem dalam kelas arbitrer',
        (file) => {
            const rawSizeClass = /[a-z]-\[[^\]]*[0-9.]+(px|rem|svh)[^\]]*\]/;

            expect(source(file)).not.toMatch(rawSizeClass);
        },
    );

    it.each(files)('%s tidak menyimpan nilai px sebagai konstanta', (file) => {
        expect(source(file)).not.toMatch(/=\s*'[0-9.]+px'/);
    });

    it('judul panel kanan dan panel probing memakai token ukuran judul', () => {
        expect(source('tooth-inspector.tsx')).toContain(
            'text-(length:--odo-text-title-lg)',
        );
        expect(source('probing-header.tsx')).toContain(
            'text-(length:--odo-text-title-md)',
        );
    });
});

// Harapan: design/02-design-tokens-khusus.md §13 (D-1093).
describe('transisi tinggi panel detail gigi (D-1093)', () => {
    it('--odo-duration-panel bernilai 300ms', () => {
        expect(cssToken('--odo-duration-panel')).toBe('300ms');
    });

    it('AnimatedHeight memakai durasi dan kurva odontogram bernama', () => {
        const code = source('animated-height.tsx');

        expect(code).toContain('duration-(--odo-duration-panel)');
        expect(code).toContain('ease-(--odo-ease-enter)');
        expect(code).not.toContain('duration-300');
        expect(code).not.toContain('ease-out');
    });

    // Penjaga gerak yang dikurangi, hijau sejak sebelum perubahan.
    it('transisinya tetap mati bila gerak dikurangi', () => {
        expect(source('animated-height.tsx')).toContain(
            'motion-reduce:transition-none',
        );
    });
});

// Harapan: design/02-design-tokens-khusus.md §14.2 (D-426): bila kelas grid standar setara, pakai kelas standar.
describe('satu kolom di layar gigi memakai kelas grid standar (D-426)', () => {
    it('tidak ada berkas komponen yang menulis satu kolom dengan nilai arbitrer', () => {
        const offenders = readdirSync('resources/js/components/odontogram')
            .filter(
                (file) => file.endsWith('.tsx') && !file.endsWith('.test.tsx'),
            )
            .filter((file) =>
                source(file).includes('grid-cols-[minmax(0,1fr)]'),
            );

        expect(offenders).toEqual([]);
    });

    // Penjaga batas, hijau sejak awal: di layar detail kelas satu kolom digabung dengan kolom lebar lewat cn().
    it('penggabungan cn() tetap memuat satu kolom dan kolom lebar layar detail', () => {
        const code = source('tooth-detail.tsx');
        const merged = cn(
            'grid grid-cols-1',
            'lg:grid-cols-(--odo-detail-columns)',
        ).split(' ');

        expect(code).toContain('grid min-h-0 flex-1 grid-cols-1 gap-4');
        expect(code).toContain('lg:grid-cols-(--odo-detail-columns)');
        expect(code).toContain('DETAIL_COLUMNS,');
        expect(merged).toContain('grid-cols-1');
        expect(merged).toContain('lg:grid-cols-(--odo-detail-columns)');
    });
});
