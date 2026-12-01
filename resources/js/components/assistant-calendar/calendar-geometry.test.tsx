import { describe, expect, it } from 'vite-plus/test';

import {
    assignLanes,
    CARD_UNITS,
    columnGaps,
    hourHeightStyle,
    shortestSessionMinutes,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    makeColumn,
    makeException,
    makeSession,
} from '@/components/assistant-calendar/calendar-fixtures';

// Harapan: design/02 §7.4 (`--slot-top`/`--slot-height` = menit × `--slot-hour-height` ÷ 60 (D-312 U6: tinggi jam menyesuaikan sesi terpendek), relatif awal sumbu),
// design/04 §14.4 (sesi beririsan), §14.6 (celah, Tidak tersedia, Cuti, Tidak ada sesi), 03 §2.2 (menit di zona sumbu).
const AXIS = { start_hour: 8, end_hour: 17 };

/** Bilangan menit di dalam `calc(<menit> * var(--slot-hour-height) / 60)`. */
function minutesOf(value: unknown): number {
    const match =
        /^calc\(\s*(-?\d+(?:\.\d+)?)\s*\*\s*var\(--slot-hour-height\)\s*\/\s*60\s*\)$/.exec(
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

// Keputusan USER T1 (1 Des 2026, D-312 U6): tinggi per jam menyesuaikan sesi terpendek pada tampilan, supaya blok terpendek
// memuat judul blok + satu kartu utuh; bila tidak ada sesi pendek tetap `--calendar-hour-height` (96px). Satu skala untuk
// semua blok (tanpa tinggi minimum per blok). Angka dasar dalam satuan skala spasi (1 = 4px) dari konstanta kode.
const SPACING_PX = 4;
const TOKEN_HOUR_HEIGHT_PX = 96;

/** Hasil `--slot-hour-height` dalam px: `max(token, spacing × unit × 60 ÷ menit)` atau token polos. */
function hourHeightPx(minutes: number | null): number {
    const value = String(
        (hourHeightStyle(minutes) as Record<string, unknown>)[
            '--slot-hour-height'
        ],
    );

    if (value === 'var(--calendar-hour-height)') {
        return TOKEN_HOUR_HEIGHT_PX;
    }

    const match =
        /^max\(var\(--calendar-hour-height\), calc\(var\(--spacing\) \* (\d+) \* 60 \/ (\d+)\)\)$/.exec(
            value,
        );

    expect(match, value).not.toBeNull();

    return Math.max(
        TOKEN_HOUR_HEIGHT_PX,
        (SPACING_PX * Number(match?.[1]) * 60) / Number(match?.[2]),
    );
}

describe('shortestSessionMinutes', () => {
    it('sesi terpendek dari semua kolom, menurut panjang yang tampil (menit terpotong)', () => {
        expect(
            shortestSessionMinutes([
                makeColumn({
                    sessions: [
                        makeSession({ start_minute: 540, end_minute: 720 }),
                        makeSession({ start_minute: 780, end_minute: 810 }),
                    ],
                }),
                makeColumn({
                    sessions: [
                        makeSession({ start_minute: 480, end_minute: 600 }),
                    ],
                }),
            ]),
        ).toBe(30);
    });

    it('tanpa sesi: null', () => {
        expect(shortestSessionMinutes([makeColumn()])).toBeNull();
    });
});

describe('hourHeightStyle — tinggi jam menyesuaikan sesi terpendek (T1)', () => {
    it('tanpa sesi: tetap token 96px', () => {
        expect(hourHeightPx(null)).toBe(96);
    });

    it('sesi 30 menit: ±240px per jam; blok 30 menit memuat header + satu kartu (≥ 8 + 14 + 14 satuan = 120px)', () => {
        const height = hourHeightPx(30);

        expect(height).toBe(240);
        expect((height * 30) / 60).toBeGreaterThanOrEqual(
            SPACING_PX * (CARD_UNITS + 14 + 2),
        );
    });

    it('sesi panjang (3 jam): tidak membesar, tetap 96px', () => {
        expect(hourHeightPx(180)).toBe(96);
    });

    it('tidak pernah di bawah token 96px dan monoton: sesi makin pendek, jam makin tinggi', () => {
        const heights = [180, 120, 90, 60, 45, 30, 15].map(hourHeightPx);

        for (const height of heights) {
            expect(height).toBeGreaterThanOrEqual(96);
        }

        expect([...heights].sort((a, b) => a - b)).toEqual(heights);
    });
});
