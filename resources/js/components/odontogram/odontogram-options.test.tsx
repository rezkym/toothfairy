import { describe, expect, it } from 'vite-plus/test';

import { draftEntry } from '@/test-support/odontogram/odontogram-fixture';
import {
    CONDITION_ABBREVIATIONS,
    conditionAbbreviation,
    initialOdontogramMode,
    odontogramDiff,
    odontogramLayout,
    sameEntries,
    toothAriaLabel,
    toothDetailLines,
} from '@/components/odontogram/odontogram-options';

// Harapan: PRD ODONTO-01 (FDI permanen 11-18/21-28/31-38/41-48, susu 51-55/61-65/71-75/81-85, tampilan beralih/
// menggabungkan), domains/07-odontogram/ui.md §2.4 (empat kuadran dua baris 18→11 | 21→28 / 48→41 | 31→38; aria-label "Gigi 36, Karies,
// permukaan oklusal"; singkatan selama simbol kosong), domains/07-odontogram/spec.md §6.7, keputusan D-180 a/b/g (Campuran 4 baris, mode awal
// dari data, 15 singkatan, sheet diff hanya baris berbeda).
describe('odontogramLayout', () => {
    const teeth = (mode: Parameters<typeof odontogramLayout>[0]) =>
        odontogramLayout(mode).map((row) => ({
            jaw: row.jaw,
            quadrants: row.quadrants.map((quadrant) => [
                quadrant.label,
                quadrant.teeth,
            ]),
        }));

    it('Permanen: dua baris empat kuadran FDI urut domains/07-odontogram/ui.md §2.4', () => {
        expect(teeth('permanent')).toEqual([
            {
                jaw: 'upper',
                quadrants: [
                    ['Rahang atas kanan', [18, 17, 16, 15, 14, 13, 12, 11]],
                    ['Rahang atas kiri', [21, 22, 23, 24, 25, 26, 27, 28]],
                ],
            },
            {
                jaw: 'lower',
                quadrants: [
                    ['Rahang bawah kanan', [48, 47, 46, 45, 44, 43, 42, 41]],
                    ['Rahang bawah kiri', [31, 32, 33, 34, 35, 36, 37, 38]],
                ],
            },
        ]);
    });

    it('Susu: 55→51 | 61→65 / 85→81 | 71→75', () => {
        expect(teeth('primary')).toEqual([
            {
                jaw: 'upper',
                quadrants: [
                    ['Rahang atas kanan', [55, 54, 53, 52, 51]],
                    ['Rahang atas kiri', [61, 62, 63, 64, 65]],
                ],
            },
            {
                jaw: 'lower',
                quadrants: [
                    ['Rahang bawah kanan', [85, 84, 83, 82, 81]],
                    ['Rahang bawah kiri', [71, 72, 73, 74, 75]],
                ],
            },
        ]);
    });

    it('Campuran: empat baris — permanen atas, susu atas, susu bawah, permanen bawah (52 gigi)', () => {
        const rows = odontogramLayout('mixed');

        expect(rows.map((row) => row.quadrants[0].teeth[0])).toEqual([
            18, 55, 85, 48,
        ]);
        expect(rows.map((row) => row.jaw)).toEqual([
            'upper',
            'upper',
            'lower',
            'lower',
        ]);
        expect(
            rows.flatMap((row) => row.quadrants.flatMap((q) => q.teeth)),
        ).toHaveLength(52);
    });
});

describe('initialOdontogramMode', () => {
    it('Permanen bila kosong/hanya permanen, Susu bila hanya susu, Campuran bila keduanya', () => {
        expect(initialOdontogramMode([])).toBe('permanent');
        expect(initialOdontogramMode([36, 11])).toBe('permanent');
        expect(initialOdontogramMode([55, 71])).toBe('primary');
        expect(initialOdontogramMode([36, 55])).toBe('mixed');
    });
});

describe('conditionAbbreviation', () => {
    it('15 singkatan per code domains/07-odontogram/spec.md §6.7 (D-180 b)', () => {
        expect(CONDITION_ABBREVIATIONS).toEqual({
            healthy: 'SOU',
            caries: 'CAR',
            filling: 'TMB',
            temporary_filling: 'TMS',
            root_remnant: 'RRX',
            missing: 'MIS',
            extracted: 'CBT',
            crown: 'MKT',
            bridge: 'JBT',
            root_canal_treatment: 'PSA',
            denture: 'GTR',
            implant: 'IMP',
            unerupted_impacted: 'UNE',
            mobile: 'GYG',
            fracture: 'FRK',
        });
    });

    it('simbol klinik menang; code tak dikenal atau kondisi tanpa code → 3 huruf awal label kapital', () => {
        expect(
            conditionAbbreviation({
                code: 'caries',
                label: 'Karies (berlubang)',
                symbol: null,
            }),
        ).toBe('CAR');
        expect(
            conditionAbbreviation({
                code: 'caries',
                label: 'Karies (berlubang)',
                symbol: 'K',
            }),
        ).toBe('K');
        expect(
            conditionAbbreviation({
                code: 'abrasion',
                label: 'abrasi gigi',
                symbol: null,
            }),
        ).toBe('ABR');
        expect(conditionAbbreviation({ code: null, label: 'Fluorosis' })).toBe(
            'FLU',
        );
    });
});

describe('teks gigi', () => {
    const caries = draftEntry({
        surface: 'occlusal',
        surface_label: 'Oklusal/Insisal',
    });
    const filling = draftEntry({
        surface: null,
        surface_label: 'Seluruh gigi',
        tooth_condition_id: 3,
        condition_label: 'Tambalan',
    });

    it('aria-label pola domains/07-odontogram/ui.md §3.2: tiap entri "kondisi, permukaan …" dipisah titik koma', () => {
        expect(toothAriaLabel(36, [caries, filling])).toBe(
            'Gigi 36, Karies (berlubang), permukaan oklusal/insisal; Tambalan, seluruh gigi',
        );
        expect(toothAriaLabel(11, [])).toBe('Gigi 11, belum ada kondisi');
    });

    it('teks lengkap (hover/fokus, D-180 b): "kondisi · permukaan" per entri, kosong "Belum ada kondisi"', () => {
        expect(toothDetailLines([caries, filling])).toEqual([
            'Karies (berlubang) · Oklusal/Insisal',
            'Tambalan · Seluruh gigi',
        ]);
        expect(toothDetailLines([])).toEqual(['Belum ada kondisi']);
    });
});

describe('sameEntries', () => {
    it('membandingkan himpunan (urutan diabaikan); catatan kosong = null', () => {
        const a = draftEntry({ tooth_number: 11 });
        const b = draftEntry({ tooth_number: 36, note: '' });

        expect(sameEntries([a, b], [{ ...b, note: null }, a])).toBe(true);
        expect(sameEntries([a], [{ ...a, tooth_condition_id: 9 }])).toBe(false);
        expect(sameEntries([a], [a, b])).toBe(false);
    });
});

describe('odontogramDiff', () => {
    const row = (
        tooth: number,
        surface: string | null,
        condition: string,
        note: string | null = null,
    ) => ({
        tooth_number: tooth,
        surface,
        surface_label: surface === null ? 'Seluruh gigi' : 'Oklusal/Insisal',
        condition_label: condition,
        note,
    });

    it('hanya baris yang berbeda; sisanya dihitung sebagai tidak berubah (D-180 g)', () => {
        const same = row(11, null, 'Sehat/normal');
        const result = odontogramDiff(
            [
                same,
                row(36, 'occlusal', 'Karies (berlubang)'),
                row(46, null, 'Goyang'),
            ],
            [
                same,
                row(36, 'occlusal', 'Tambalan', 'Komposit'),
                row(48, null, 'Sisa akar'),
            ],
        );

        expect(result).toEqual({
            before: [
                row(36, 'occlusal', 'Karies (berlubang)'),
                row(46, null, 'Goyang'),
            ],
            after: [
                row(36, 'occlusal', 'Tambalan', 'Komposit'),
                row(48, null, 'Sisa akar'),
            ],
            unchanged: 1,
        });
    });
});
