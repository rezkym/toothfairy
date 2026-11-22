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
