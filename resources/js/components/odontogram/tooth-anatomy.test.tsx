import { describe, expect, it } from 'vite-plus/test';

import {
    toothGeometry,
    toothInfo,
} from '@/components/odontogram/tooth-anatomy';

/** Pusat x path elips daerah ("M{x-rx} {y}A…"): cukup untuk tahu sisi kiri/kanan. */
function regionStartX(d: string | undefined): number {
    return Number(/^M(-?[\d.]+)/.exec(d ?? '')?.[1]);
}

describe('tooth-anatomy', () => {
    it('nama gigi FDI dan rahang; susu ditandai', () => {
        expect(toothInfo(23).name).toBe('Kaninus kiri atas');
        expect(toothInfo(46).name).toBe('Molar pertama kanan bawah');
        expect(toothInfo(54)).toMatchObject({
            primary: true,
            jaw: 'upper',
            side: 'right',
        });
    });

    it('mesial selalu menghadap garis tengah: kiri layar untuk gigi kiri pasien, kanan layar untuk gigi kanan', () => {
        const left = toothGeometry(23, 'buccal', false);
        const right = toothGeometry(13, 'buccal', false);

        expect(regionStartX(left.regions.mesial)).toBeLessThan(left.width / 2);
        expect(regionStartX(right.regions.mesial)).toBeGreaterThan(
            right.width / 2,
        );
    });

    it('tampak bukal tanpa daerah lingual dan sebaliknya; oklusal memuat lima permukaan', () => {
        expect(
            toothGeometry(36, 'buccal', true).regions.lingual,
        ).toBeUndefined();
        expect(
            toothGeometry(36, 'lingual', true).regions.buccal,
        ).toBeUndefined();
        expect(
            Object.keys(toothGeometry(36, 'occlusal', true).regions).sort(),
        ).toEqual(['buccal', 'distal', 'lingual', 'mesial', 'occlusal']);
    });
});
