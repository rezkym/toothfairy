import { describe, expect, it } from 'vite-plus/test';

import {
    draftEntry,
    toothConditions,
} from '@/test-support/odontogram/odontogram-fixture';
import {
    conditionColor,
    groupConditions,
    toothMarks,
} from '@/components/odontogram/odontogram-marks';
import { toothGeometry } from '@/components/odontogram/tooth-anatomy';

describe('odontogram-marks', () => {
    it('gigi hilang = transparan, sisa akar = mahkota pudar, lainnya diwarnai per permukaan', () => {
        const missing = toothMarks(
            [draftEntry({ surface: null, tooth_condition_id: 6 })],
            toothConditions,
        );
        const remnant = toothMarks(
            [draftEntry({ surface: null, tooth_condition_id: 5 })],
            toothConditions,
        );
        const caries = toothMarks([draftEntry()], toothConditions);

        expect(missing).toEqual({ marks: [], presence: 'absent', canal: null });
        expect(remnant.presence).toBe('remnant');
        expect(caries.marks).toEqual([
            {
                key: 'occlusal-2',
                surface: 'occlusal',
                color: 'var(--primary)',
                tone: 'recorded',
            },
        ]);
    });

    it('warna klinik sah dipakai; kosong/tidak sah → warna token', () => {
        const colored = toothConditions.map((condition) =>
            condition.id === 2 ? { ...condition, color: '#8B5CF6' } : condition,
        );

        expect(conditionColor(2, colored)).toBe('#8B5CF6');
        expect(conditionColor(3, colored)).toBe('var(--primary)');
    });

    it('kelompok kartu hanya mengelompokkan kondisi master; code tak dikenal masuk "Lainnya"', () => {
        const groups = groupConditions([
            ...toothConditions,
            {
                id: 99,
                code: 'abrasion',
                label: 'Abrasi',
                symbol: null,
                color: null,
            },
        ]);

        expect(groups.map((group) => group.label)).toEqual([
            'Hilang atau dicabut',
            'Patologi',
            'Restorasi',
            'Sehat',
            'Lainnya',
        ]);
        expect(groups.flatMap((group) => group.items)).toHaveLength(16);
    });

    it('D-252: perawatan saluran akar = garis kanal di akar (bukan warna mahkota); sisa akar = hanya akar', () => {
        const psa = toothConditions.find(
            (item) => item.code === 'root_canal_treatment',
        )!;
        const rrx = toothConditions.find(
            (item) => item.code === 'root_remnant',
        )!;
        const marks = toothMarks(
            [draftEntry({ tooth_number: 11, tooth_condition_id: psa.id })],
            toothConditions,
        );

        expect(marks.marks).toHaveLength(0);
        expect(marks.canal).not.toBeNull();
        expect(
            toothMarks(
                [
                    draftEntry({
                        tooth_number: 11,
                        surface: null,
                        tooth_condition_id: rrx.id,
                    }),
                ],
                toothConditions,
            ).presence,
        ).toBe('remnant');
        expect(toothGeometry(16, 'buccal', false).canals).toHaveLength(3);
    });
});
