import { describe, expect, it } from 'vite-plus/test';

import { readFileSync } from 'node:fs';
import {
    assignLanes,
    CALENDAR_HOUR_PX,
    columnGaps,
    fitSessionBoxes,
    sessionHeightPx,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import type { SessionFit } from '@/components/assistant-calendar/calendar-geometry';
import {
    makeColumn,
    makeException,
    makeSession,
} from '@/components/assistant-calendar/calendar-fixtures';

// Harapan: design/02 §7.4 (`--slot-top`/`--slot-height` = menit × `--calendar-hour-height` ÷ 60, skala TETAP 80px, D-314; relatif awal sumbu),
// design/04 §14.4 (sesi beririsan), §14.6 (celah, Tidak tersedia, Cuti, Tidak ada sesi), 03 §2.2 (menit di zona sumbu).
const AXIS = { start_hour: 8, end_hour: 17 };

/** Bilangan menit di dalam `calc(<menit> * var(--calendar-hour-height) / 60)` (D-314: tanpa skala dinamis). */
function minutesOf(value: unknown): number {
    const match =
        /^calc\(\s*(-?\d+(?:\.\d+)?)\s*\*\s*var\(--calendar-hour-height\)\s*\/\s*60\s*\)$/.exec(
            String(value),
        );

    expect(match, String(value)).not.toBeNull();

    return Number(match?.[1]);
}

describe('slotStyle (D-310 butir 10)', () => {
    it('posisi dan tinggi dari menit relatif awal sumbu, hanya lewat variabel --slot-*', () => {
        const style = slotStyle(540, 720, AXIS.start_hour) as Record<
            string,
            unknown
        >;

        expect(Object.keys(style).sort()).toEqual([
            '--slot-height',
            '--slot-top',
        ]);
        expect(minutesOf(style['--slot-top'])).toBe(60);
        expect(minutesOf(style['--slot-height'])).toBe(180);
    });

    it('sesi yang mulai tepat di awal sumbu berada di puncak (0)', () => {
        const style = slotStyle(480, 600, 8) as Record<string, unknown>;

        expect(minutesOf(style['--slot-top'])).toBe(0);
        expect(minutesOf(style['--slot-height'])).toBe(120);
    });
});

describe('assignLanes — sesi beririsan di satu kolom (design/04 §14.4)', () => {
    it('sesi tidak beririsan: satu lajur penuh', () => {
        const a = makeSession({ id: 1, start_minute: 480, end_minute: 600 });
        const b = makeSession({ id: 2, start_minute: 600, end_minute: 720 });

        expect(
            assignLanes([b, a]).map(({ session, lane, lanes }) => [
                session.id,
                lane,
                lanes,
            ]),
        ).toEqual([
            [1, 0, 1],
            [2, 0, 1],
        ]);
    });

    it('sesi beririsan: berdampingan, lajur sama banyak di satu kelompok', () => {
        const a = makeSession({ id: 1, start_minute: 540, end_minute: 720 });
        const b = makeSession({ id: 2, start_minute: 600, end_minute: 780 });
        const c = makeSession({ id: 3, start_minute: 800, end_minute: 900 });

        expect(
            assignLanes([a, b, c]).map(({ session, lane, lanes }) => [
                session.id,
                lane,
                lanes,
            ]),
        ).toEqual([
            [1, 0, 2],
            [2, 1, 2],
            [3, 0, 1],
        ]);
    });
});

describe('columnGaps (design/04 §14.6)', () => {
    it('kolom tanpa sesi dan tanpa Cuti: satu celah "Tidak ada sesi" seluruh sumbu', () => {
        expect(columnGaps(makeColumn(), AXIS)).toEqual([
            {
                kind: 'no-session',
                start_minute: 480,
                end_minute: 1020,
                exceptions: [],
                showChip: true,
            },
        ]);
    });

    it('celah di luar sesi = "Tidak tersedia"; sesi menutupi pola', () => {
        const column = makeColumn({
            sessions: [makeSession({ start_minute: 540, end_minute: 720 })],
        });

        expect(
            columnGaps(column, AXIS).map((gap) => [
                gap.kind,
                gap.start_minute,
                gap.end_minute,
                gap.showChip,
            ]),
        ).toEqual([
            ['unavailable', 480, 540, true],
            ['unavailable', 720, 1020, true],
        ]);
    });

    it('sesi beririsan dihitung sebagai satu rentang tertutup', () => {
        const column = makeColumn({
            sessions: [
                makeSession({ id: 1, start_minute: 540, end_minute: 720 }),
                makeSession({ id: 2, start_minute: 600, end_minute: 780 }),
            ],
        });

        expect(
            columnGaps(column, AXIS).map((gap) => [
                gap.start_minute,
                gap.end_minute,
            ]),
        ).toEqual([
            [480, 540],
            [780, 1020],
        ]);
    });

    it('Cuti sehari + sesi: pola Cuti hanya di luar sesi; chip hanya di celah Cuti pertama (W3)', () => {
        const exception = makeException();
        const column = makeColumn({
            sessions: [makeSession({ start_minute: 600, end_minute: 720 })],
            exceptions: [exception],
        });
        const gaps = columnGaps(column, AXIS);

        expect(
            gaps.map((gap) => [
                gap.kind,
                gap.start_minute,
                gap.end_minute,
                gap.showChip,
            ]),
        ).toEqual([
            ['leave', 480, 600, true],
            ['leave', 720, 1020, false],
        ]);
        expect(gaps[0].exceptions).toEqual([exception]);
    });

    it('Cuti sebagian hari: bagian di luar Cuti tetap "Tidak tersedia"', () => {
        const column = makeColumn({
            exceptions: [makeException({ start_minute: 0, end_minute: 600 })],
            sessions: [makeSession({ start_minute: 900, end_minute: 960 })],
        });

        expect(
            columnGaps(column, AXIS).map((gap) => [
                gap.kind,
                gap.start_minute,
                gap.end_minute,
            ]),
        ).toEqual([
            ['leave', 480, 600],
            ['unavailable', 600, 900],
            ['unavailable', 960, 1020],
        ]);
    });

    it('Cuti tanpa sesi: seluruh kolom Cuti, bukan "Tidak ada sesi"', () => {
        const gaps = columnGaps(
            makeColumn({ exceptions: [makeException()] }),
            AXIS,
        );

        expect(gaps.map((gap) => gap.kind)).toEqual(['leave']);
        expect(gaps[0].showChip).toBe(true);
    });
});
describe('skala tetap (D-314): tanpa skala dinamis sesi terpendek', () => {
    it('token CSS --calendar-hour-height = --spacing(20) dan konstanta TS 80px berpasangan', () => {
        const css = readFileSync('resources/css/app.css', 'utf8');

        expect(css).toMatch(/--calendar-hour-height:\s*--spacing\(20\);/);
        expect(CALENDAR_HOUR_PX).toBe(20 * 4);
        expect(css).not.toMatch(/--slot-hour-height/);
    });

    it('tinggi pita dalam px = menit × 80 ÷ 60', () => {
        expect(sessionHeightPx(30)).toBe(40);
        expect(sessionHeightPx(60)).toBe(80);
        expect(sessionHeightPx(180)).toBe(240);
    });
});

/** Ringkasan hasil aturan muat agar tabel contoh terbaca. */
function summary(fit: SessionFit): string {
    const parts: string[] = [];

    if (fit.showLabel) {
        parts.push('label');
    }

    if (fit.visibleCount > 0) {
        parts.push(`${fit.visibleCount} kotak`);
    }

    if (fit.showRegister) {
        parts.push('Daftarkan');
    }

    if (fit.chip?.kind === 'more') {
        parts.push(`chip +${fit.chip.hidden}`);
    }

    if (fit.chip?.kind === 'all') {
        parts.push(`chip ${fit.chip.total}`);
    }

    if (fit.chip?.kind === 'register') {
        parts.push('chip Daftarkan');
    }

    return parts.join(' + ') || 'kosong';
}

// Harapan: tabel "Contoh terhitung" design/04 §14.4 (desktop B 32, C 24; ponsel B = C = 44; label 16; padding 8; gap 8).
describe('fitSessionBoxes — aturan muat pita (design/04 §14.4, D-313 (ii)/(iii))', () => {
    it.each([
        // [menit, pendaftaran, walk-in, desktop, ponsel]
        [30, 0, true, 'Daftarkan', 'Daftarkan'],
        [30, 0, false, 'label', 'label'],
        [30, 1, false, '1 kotak', '1 kotak'],
        [30, 1, true, 'chip 1', 'chip 1'],
        [30, 2, true, 'chip 2', 'chip 2'],
        [30, 4, false, 'chip 4', 'chip 4'],
        [60, 0, true, 'label + Daftarkan', 'label + Daftarkan'],
        [60, 1, false, 'label + 1 kotak', 'label + 1 kotak'],
        [60, 1, true, '1 kotak + Daftarkan', 'chip 1'],
        [60, 2, false, '2 kotak', 'chip 2'],
        [60, 2, true, '1 kotak + chip +1', 'chip 2'],
        [60, 5, true, '1 kotak + chip +4', 'chip 5'],
        [60, 5, false, '1 kotak + chip +4', 'chip 5'],
        [
            180,
            3,
            true,
            'label + 3 kotak + Daftarkan',
            'label + 3 kotak + Daftarkan',
        ],
        [
            180,
            4,
            true,
            'label + 4 kotak + Daftarkan',
            'label + 3 kotak + chip +1',
        ],
        [180, 5, true, '5 kotak + Daftarkan', 'label + 3 kotak + chip +2'],
        [
            180,
            7,
            true,
            'label + 4 kotak + chip +3',
            'label + 3 kotak + chip +4',
        ],
        [180, 4, false, 'label + 4 kotak', 'label + 4 kotak'],
        [180, 5, false, 'label + 5 kotak', 'label + 3 kotak + chip +2'],
        [180, 6, false, '6 kotak', 'label + 3 kotak + chip +3'],
        [
            180,
            8,
            false,
            'label + 4 kotak + chip +4',
            'label + 3 kotak + chip +5',
        ],
    ])(
        '%i menit, %i pendaftaran, walk-in %s: desktop "%s", ponsel "%s"',
        (minutes, count, walkIn, desktop, phone) => {
            const height = sessionHeightPx(minutes);

            expect(summary(fitSessionBoxes(height, count, walkIn, false))).toBe(
                desktop,
            );
            expect(summary(fitSessionBoxes(height, count, walkIn, true))).toBe(
                phone,
            );
        },
    );

    it('chip "Daftarkan" hanya di desktop: 55 menit + 1 pendaftaran + walk-in, dan 25 menit tanpa pendaftaran', () => {
        expect(
            summary(fitSessionBoxes(sessionHeightPx(55), 1, true, false)),
        ).toBe('1 kotak + chip Daftarkan');
        expect(
            summary(fitSessionBoxes(sessionHeightPx(25), 0, true, false)),
        ).toBe('chip Daftarkan');
    });

    it('ponsel, pita < 52px: tepat satu kontrol setinggi pita tanpa padding atas-bawah', () => {
        const height = sessionHeightPx(30);

        expect(fitSessionBoxes(height, 0, true, true).singleControl).toBe(true);
        expect(fitSessionBoxes(height, 1, false, true).singleControl).toBe(
            true,
        );
        expect(fitSessionBoxes(height, 3, true, true).singleControl).toBe(true);
        expect(fitSessionBoxes(height, 0, false, true).singleControl).toBe(
            false,
        );
        expect(fitSessionBoxes(height, 1, false, false).singleControl).toBe(
            false,
        );
        expect(
            fitSessionBoxes(sessionHeightPx(60), 0, true, true).singleControl,
        ).toBe(false);
    });

    it('setiap pita yang menerima walk-in punya tepat satu jalur fokus ke walk-in (area Daftarkan XOR chip)', () => {
        for (const minutes of [15, 25, 30, 45, 55, 60, 90, 120, 180, 240]) {
            for (let count = 0; count <= 8; count++) {
                for (const phone of [false, true]) {
                    const fit = fitSessionBoxes(
                        sessionHeightPx(minutes),
                        count,
                        true,
                        phone,
                    );

                    expect(fit.showRegister !== (fit.chip !== null)).toBe(true);
                }
            }
        }
    });

    it('tanpa walk-in tidak pernah ada area Daftarkan; pendaftaran tersembunyi selalu terhitung di chip', () => {
        for (const minutes of [15, 30, 60, 180]) {
            for (let count = 0; count <= 8; count++) {
                const fit = fitSessionBoxes(
                    sessionHeightPx(minutes),
                    count,
                    false,
                    false,
                );
                const hidden =
                    fit.chip?.kind === 'more'
                        ? fit.chip.hidden
                        : fit.chip?.kind === 'all'
                          ? fit.chip.total
                          : 0;

                expect(fit.showRegister).toBe(false);
                expect(fit.visibleCount + hidden).toBe(count);
            }
        }
    });
});
