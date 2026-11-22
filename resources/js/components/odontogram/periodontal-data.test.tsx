import { describe, expect, it } from 'vite-plus/test';

import {
    clinicalToothOrder,
    periodontalChart,
    toothFlags,
} from '@/components/odontogram/periodontal-data';
import type { PeriodontalMeasurement } from '@/components/odontogram/periodontal-data';

function measurement(
    overrides: Partial<PeriodontalMeasurement> &
        Pick<PeriodontalMeasurement, 'tooth_number' | 'site'>,
): PeriodontalMeasurement {
    return {
        probing_depth_mm: null,
        recession_mm: null,
        bleeding: false,
        plaque: false,
        pus: false,
        tartar: false,
        ...overrides,
    };
}

describe('periodontal-data', () => {
    it('urutan klinis probing 18→11, 21→28, 38→31, 41→48; susu 55→51, 61→65, 75→71, 81→85', () => {
        expect(clinicalToothOrder('permanent')).toEqual([
            18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28, 38,
            37, 36, 35, 34, 33, 32, 31, 41, 42, 43, 44, 45, 46, 47, 48,
        ]);
        expect(clinicalToothOrder('primary')).toEqual([
            55, 54, 53, 52, 51, 61, 62, 63, 64, 65, 75, 74, 73, 72, 71, 81, 82,
            83, 84, 85,
        ]);
        expect(clinicalToothOrder('mixed')).toHaveLength(52);
    });

    it('grafik hanya memuat sisi yang punya kedalaman poket; resesi ikut sisi itu; titik = gabungan bukal dan lingual', () => {
        const rows = [
            measurement({
                tooth_number: 23,
                site: 'mid_buccal',
                probing_depth_mm: 4,
                recession_mm: 1,
            }),
            measurement({
                tooth_number: 23,
                site: 'disto_lingual',
                bleeding: true,
            }),
            measurement({
                tooth_number: 24,
                site: 'mesio_buccal',
                plaque: true,
            }),
        ];

        expect(periodontalChart(rows)).toEqual({
            23: { buccal: [0, 4, 0], recession: { buccal: [0, 1, 0] } },
        });
        expect(toothFlags(rows, 23, 'bleeding')).toEqual([true, false, false]);
        expect(toothFlags(rows, 24, 'plaque')).toEqual([false, false, true]);
    });
});
