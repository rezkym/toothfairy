import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vite-plus/test';

import {
    ARCH_MIDLINE_PAD_MM,
    ARCH_STACK_GAP_MM,
    CHIP_SLOT_PX,
    FLAG_LEGEND_PX,
    INNER_PAD_PX,
} from '@/components/odontogram/arch-layout';
import { EASE_ENTER } from '@/components/odontogram/odontogram-transition';

const css = readFileSync('resources/css/odontogram.css', 'utf8');

/** Nilai token CSS `--nama: nilai;` di `odontogram.css`. */
function cssToken(name: string): string {
    const match = new RegExp(`${name}:\\s*([^;]+);`).exec(css);

    if (match === null) {
        throw new Error(`Token ${name} tidak ada di odontogram.css`);
    }

    return match[1].trim();
}

describe('arch-layout: nilai TS yang berpasangan dengan kelas CSS', () => {
    it('MT-T12.5-03: jarak tumpuk tampak bukal–oklusal sama dengan token CSS', () => {
        expect(cssToken('--odo-stack-gap')).toBe(String(ARCH_STACK_GAP_MM));
    });

    it('MT-T12.5-03: bantalan garis tengah sama dengan token CSS', () => {
        expect(cssToken('--odo-midline-pad')).toBe(String(ARCH_MIDLINE_PAD_MM));
    });

    it('MT-T12.5-03: tinggi slot chip sama dengan token CSS', () => {
        expect(cssToken('--odo-chip-slot')).toBe(`${CHIP_SLOT_PX}px`);
    });

    it('MT-T12.5-03: ruang keterangan baris titik sama dengan token CSS', () => {
        expect(cssToken('--odo-flag-legend')).toBe(`${FLAG_LEGEND_PX}px`);
    });

    it('MT-T12.5-03: bantalan dalam grafik dua sisi sama dengan token CSS', () => {
        expect(cssToken('--odo-inner-pad')).toBe(`${INNER_PAD_PX / 2}px`);
    });

    it('MT-T12.5-03: kurva gerak JS sama dengan token --odo-ease-enter', () => {
        expect(cssToken('--odo-ease-enter')).toBe(EASE_ENTER);
    });
});

/** Isi aturan yang pemilihnya persis `selector` (awal baris, tanpa pemilih lain), spasi dirapikan. */
function cssRule(selector: string): string {
    const match = new RegExp(
        `^${selector.replace('.', '\\.')} \\{([^}]*)\\}`,
        'm',
    ).exec(css);

    if (match === null) {
        throw new Error(`Aturan ${selector} tidak ada di odontogram.css`);
    }

    return match[1].replace(/\s+/g, ' ');
}

// Harapan: design/02-design-tokens-khusus.md §13 (D-1094): jarak dalam mm anatomi ditulis sebagai rumus di kelas bernama.
describe('arch-layout: rumus jarak grafik ada di kelas bernama', () => {
    it('jarak tumpuk tampak bukal–oklusal di .odo-tooth-stack', () => {
        expect(cssRule('.odo-tooth-stack')).toContain(
            'gap: calc(var(--odo-mm) * var(--odo-stack-gap));',
        );
    });

    it.each([
        ['.odo-midline-end', 'padding-right'],
        ['.odo-midline-start', 'padding-left'],
    ])('bantalan garis tengah di %s', (selector, property) => {
        expect(cssRule(selector)).toContain(
            `${property}: calc(var(--odo-mm) * var(--odo-midline-pad));`,
        );
    });

    // Karakterisasi, hijau sejak awal: rumus di atas hanya berlaku bila komponen grafik memakai kelasnya.
    it('komponen grafik memakai kelas jarak gigi', () => {
        const component = (file: string) =>
            readFileSync(`resources/js/components/odontogram/${file}`, 'utf8');

        expect(component('arch-tooth.tsx')).toContain('odo-tooth-stack');
        expect(component('odontogram-arch.tsx')).toContain('odo-midline-end');
        expect(component('odontogram-arch.tsx')).toContain('odo-midline-start');
    });

    // Penjaga jebakan, hijau sejak awal: `--odo-mm` baru ditentukan di grafik, sehingga token `:root` yang memakainya
    // menghasilkan jarak yang salah tanpa galat.
    it('tidak ada token :root yang dihitung dari --odo-mm', () => {
        const root = /^:root \{([\s\S]*?)^\}/m.exec(css)?.[1];

        expect(root).toContain('--odo-stack-gap');
        expect(root).not.toContain('var(--odo-mm)');
    });
});
