import { describe, expect, it } from 'vite-plus/test';

import { pathD } from '@/components/odontogram/periodontal-path';
import {
    detailBonePath,
    detailScaleLevels,
    toothGeometry,
} from '@/components/odontogram/tooth-anatomy';
import {
    DETAIL_SCALE_STEP_MM,
    detailLineOvershootMm,
} from '@/components/odontogram/tooth-detail-lines';

/** x (satuan gambar) awal path "M x y …". */
const startX = (d: string) => Number(d.match(/^M\s*(-?[\d.]+)/)?.[1]);

describe('Garis detail utuh', () => {
    it.each([11, 14, 16, 36, 85])(
        'gigi %i: garis merah, biru, dan skala mulai 1,5 mm di kiri ujung kurva biru (simetris), bukan 0,9 × lebar gambar',
        (tooth) => {
            const lines = toothGeometry(tooth, 'buccal', false).lines;

            expect(lines).not.toBeNull();

            const { width, neckHalf, reach } = lines!.frame;
            const curveLeft = width / 2 - neckHalf * 2.1;

            expect(reach).toBeCloseTo(
                Math.max(neckHalf * 2.1 + 15 - width / 2, 0),
                5,
            );
            expect(reach).toBeLessThan(width * 0.9);

            for (const d of [
                lines!.gum,
                pathD(detailBonePath(lines!.frame, undefined)),
                ...lines!.scale,
            ]) {
                expect(curveLeft - startX(d)).toBeCloseTo(15, 0);
            }
        },
    );

    it('ruang puncak poket: 0 tanpa data atau poket dangkal; > 0 bila kedalaman + resesi melewati akar yang tampak', () => {
        const geometry = toothGeometry(85, 'buccal', false);
        const frame = geometry.lines!.frame;

        expect(
            detailLineOvershootMm(frame, geometry.hiddenRoot, undefined, []),
        ).toBe(0);
        expect(
            detailLineOvershootMm(
                frame,
                geometry.hiddenRoot,
                [1, 1, 1],
                [0, 0, 0],
            ),
        ).toBe(0);

        const deep = detailLineOvershootMm(
            frame,
            geometry.hiddenRoot,
            [3, 4, 12],
            [0, 0, 12],
        );

        expect(deep).toBeGreaterThan(0);
        // Resesi negatif (gusi di koronal CEJ) tidak menambah puncak.
        expect(
            detailLineOvershootMm(
                frame,
                geometry.hiddenRoot,
                [3, 4, 12],
                [0, 0, -3],
            ),
        ).toBeLessThan(deep);
    });

    it('jarak garis bilangan bulat 2 mm, dihitung dari leher gigi ke arah akar (bukal: ke atas, lingual: ke bawah)', () => {
        expect(DETAIL_SCALE_STEP_MM).toBe(2);
        expect(Number.isInteger(DETAIL_SCALE_STEP_MM)).toBe(true);

        const buccal = toothGeometry(85, 'buccal', false).lines;
        const lingual = toothGeometry(85, 'lingual', true).lines;

        expect(buccal).not.toBeNull();
        expect(lingual).not.toBeNull();

        const up = detailScaleLevels(buccal!.frame);
        const down = detailScaleLevels(lingual!.frame);
        // Leher gigi = titik terdalam lekuk garis merah tanpa resesi (yC − 1,4 mm), satuan gambar 0,1 mm.
        const neck = buccal!.frame.yC - 14;

        expect(up.map(({ mm }) => mm)).toEqual([2, 4, 6, 8, 10]);
        expect(up.map(({ y }) => neck - y)).toEqual([20, 40, 60, 80, 100]);
        expect(down.map(({ y }) => lingual!.frame.height - y)).toEqual(
            up.map(({ y }) => y),
        );
        expect(buccal!.scale).toHaveLength(5);
    });
});
