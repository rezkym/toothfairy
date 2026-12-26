import { describe, expect, it } from 'vite-plus/test';

import {
    CALENDAR_TEXT,
    chipText,
    delayMarkText,
    pastHoursMarkText,
    sessionShortLabel,
} from '@/components/assistant-calendar/calendar-text';
import { readFileSync } from 'node:fs';
import {
    appointmentNeeds,
    assignLanes,
    CALENDAR_HOUR_PX,
    columnGaps,
    dayAxis,
    estimateTextPx,
    fitSessionBoxes,
    HOUR_LABEL_HEIGHT_PX,
    HOUR_LABEL_OFFSET_PX,
    hourLabelTopPx,
    NAME_MIN_PX,
    NOW_BUBBLE_HALF_PX,
    NOW_LABEL_GAP_PX,
    nowCoversHourLabel,
    pendingNeeds,
    sessionShowsStatus,
    statusFits,
    sessionHeightPx,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import type {
    BoxNeeds,
    SessionChip,
    SessionFit,
    SessionWidth,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    makeAppointment,
    makeColumn,
    makeException,
    makePendingAppointment,
    makeSession,
} from '@/test-support/assistant-calendar/calendar-fixtures';

// Harapan: design/02-design-tokens-ukuran.md §7.4 (`--slot-top`/`--slot-height` = menit × `--calendar-hour-height` ÷ 60, skala TETAP 80px, D-314; relatif awal sumbu),
// domains/08-assistant-calendar/ui-calendar-grid.md §3.1 (sesi beririsan), domains/08-assistant-calendar/ui.md §2.7 (celah, Tidak tersedia, Cuti, Tidak ada sesi), domains/08-assistant-calendar/backend.md §3 dan §5 (menit di zona sumbu).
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

describe('assignLanes — sesi beririsan di satu kolom (domains/08-assistant-calendar/ui-calendar-grid.md §3.1)', () => {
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

describe('columnGaps (domains/08-assistant-calendar/ui.md §2.7)', () => {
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

function chipSummary(chip: SessionChip): string {
    switch (chip.kind) {
        case 'more':
            return `+${chip.hidden}`;
        case 'all':
            return `${chip.total} pasien`;
        case 'register':
            return 'Daftarkan';
    }
}

/** Ringkasan hasil aturan muat agar tabel contoh terbaca; letak tombol teks: "sebaris", "di bawah", "di kepala". */
function summary(fit: SessionFit): string {
    const parts: string[] = [];

    if (fit.showLabel) {
        parts.push('label');
    }

    if (fit.sideLabel) {
        parts.push('label kiri');
    }

    if (fit.visibleCount > 0) {
        parts.push(`${fit.visibleCount} kotak`);
    }

    if (fit.showRegister) {
        parts.push('slot');
    }

    if (fit.chip !== null) {
        const place = {
            inline: ' sebaris',
            below: ' di bawah',
            head: ' di kepala',
            alone: '',
        }[fit.chipPlace];
        parts.push(`${chipSummary(fit.chip)}${place}`);
    }

    return parts.join(' + ') || 'kosong';
}

// Harapan: D-360 (keputusan user, sesi tanpa wadah) + D-371 (aturan muat anatomi baru, jawaban orchestrator
// msg_07aff2480eb2): ukuran kepala sesi 16 (h-4) · padding atas+bawah 8 · semua jarak 4 (gap-1) · kotak 32 desktop / 44
// ponsel · tombol teks "+N lainnya" 16 (h-4), ponsel 44 · slot "Daftarkan" minimal 24 (h-6), ponsel 44 (target sentuh nyata,
// tidak diperluas menimpa kotak; ponsel tidak menaruh tombol teks di kepala 16px → sebaris). Kepala tampil bila kepala + 1 kotak muat.
// Kotak sebanyak yang muat. Kotak tersembunyi → "+N lainnya" DI BAWAH kotak terakhir bila baris 16 muat, bila tidak di KANAN
// KEPALA, bila tanpa kepala SEBARIS di kanan kotak. Walk-in tanpa kotak tersembunyi → slot di sisa ruang bila ≥ 4 + 24, bila
// tidak "Daftarkan" teks di kepala (atau sebaris bila tanpa kepala). Pita yang tidak muat satu kotak → satu tombol "N pasien".
/**
 * Jalur walk-in sesi yang menerima walk-in. Desktop: tepat satu (slot XOR tombol teks; semua tombol teks membuka panel daftar
 * sesi yang memuat "Daftarkan pasien"). Ponsel (D-378 (a)): paling banyak satu; sesi berpasien tidak pernah punya tombol
 * "Daftarkan" (kotak nama didahulukan); bila tanpa slot dan tanpa tombol teks, semua kotak tampil (walk-in lewat menu
 * "Daftar walk-in"); sesi tanpa pasien tetap tepat satu jalur.
 */
function expectWalkInPath(
    fit: SessionFit,
    count: number,
    phone: boolean,
): void {
    const paths = Number(fit.showRegister) + Number(fit.chip !== null);

    if (!phone || count === 0) {
        expect(paths).toBe(1);

        return;
    }

    expect(paths).toBeLessThanOrEqual(1);
    expect(fit.chip?.kind).not.toBe('register');

    if (paths === 0) {
        expect(fit.visibleCount).toBe(count);
    }
}

describe('fitSessionBoxes — aturan muat sesi tanpa wadah (D-360, D-371)', () => {
    it.each([
        // [menit, pendaftaran, walk-in, desktop, ponsel]
        // D-372: sesi yang kepalanya tidak muat (30 menit) tetap menampilkan jam + kuota sebagai label kiri sebaris.
        [
            30,
            0,
            true,
            'label kiri + Daftarkan di kepala',
            'label kiri + Daftarkan sebaris',
        ],
        [30, 0, false, 'label', 'label'],
        [30, 1, false, 'label kiri + 1 kotak', 'label kiri + 1 kotak'],
        [
            30,
            1,
            true,
            'label kiri + 1 kotak + Daftarkan di kepala',
            // D-378 (a): ponsel selalu menampilkan kotak nama; tanpa tombol "Daftarkan" (walk-in lewat menu "Daftar walk-in").
            'label kiri + 1 kotak',
        ],
        [
            30,
            2,
            true,
            'label kiri + 1 kotak + +1 sebaris',
            'label kiri + 1 kotak + +1 sebaris',
        ],
        [
            30,
            5,
            false,
            'label kiri + 1 kotak + +4 sebaris',
            'label kiri + 1 kotak + +4 sebaris',
        ],
        [
            45,
            2,
            false,
            'label + 1 kotak + +1 di kepala',
            'label kiri + 1 kotak + +1 sebaris',
        ],
        [60, 0, true, 'label + slot', 'label + slot'],
        [60, 0, false, 'label', 'label'],
        [60, 1, false, 'label + 1 kotak', 'label + 1 kotak'],
        [
            60,
            1,
            true,
            'label + 1 kotak + Daftarkan di kepala',
            // D-378 (a): dulu "label + 1 pasien di bawah" (D-375).
            'label + 1 kotak',
        ],
        [
            60,
            2,
            false,
            'label + 1 kotak + +1 di bawah',
            'label + 1 kotak + +1 sebaris',
        ],
        [
            60,
            5,
            true,
            'label + 1 kotak + +4 di bawah',
            'label + 1 kotak + +4 sebaris',
        ],
        [
            90,
            2,
            true,
            'label + 2 kotak + Daftarkan di kepala',
            // D-378 (a): kotak tidak lagi dilipat demi "Daftarkan" (dulu D-375 "label + 1 kotak + +1 di bawah").
            'label + 2 kotak',
        ],
        [
            120,
            2,
            true,
            'label + 2 kotak + slot',
            // D-378 (a): sisa 40 < 48, slot ponsel tidak muat → tanpa jalur walk-in di kalender (dulu D-375 lipat "+1").
            'label + 2 kotak',
        ],
        [
            120,
            5,
            false,
            'label + 3 kotak + +2 di bawah',
            'label + 2 kotak + +3 sebaris',
        ],
        [180, 3, true, 'label + 3 kotak + slot', 'label + 3 kotak + slot'],
        [
            180,
            4,
            true,
            'label + 4 kotak + slot',
            // D-378 (a): dulu D-375 "label + 3 kotak + +1 di bawah".
            'label + 4 kotak',
        ],
        [
            180,
            5,
            true,
            'label + 5 kotak + slot',
            'label + 4 kotak + +1 sebaris',
        ],
        [180, 5, false, 'label + 5 kotak', 'label + 4 kotak + +1 sebaris'],
        [
            180,
            7,
            true,
            'label + 6 kotak + +1 di kepala',
            'label + 4 kotak + +3 sebaris',
        ],
        [
            180,
            8,
            false,
            'label + 6 kotak + +2 di kepala',
            'label + 4 kotak + +4 sebaris',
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

    it('pita lebih pendek dari padding + kotak (desktop 20 menit ≈ 27px): satu tombol teks saja', () => {
        const height = sessionHeightPx(20);

        expect(summary(fitSessionBoxes(height, 3, false, false))).toBe(
            'label kiri + 3 pasien',
        );
        expect(summary(fitSessionBoxes(height, 0, true, false))).toBe(
            'label kiri + Daftarkan di kepala',
        );
        expect(fitSessionBoxes(height, 3, false, false).chipPlace).toBe(
            'alone',
        );
    });

    it('ponsel, pita < 52px: satu baris kontrol setinggi pita tanpa padding atas-bawah', () => {
        const height = sessionHeightPx(30);

        expect(fitSessionBoxes(height, 0, true, true).singleControl).toBe(true);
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

    it('kepala tampil tepat bila kepala + 1 kotak muat; walk-in tidak mengubah kepala atau jumlah kotak', () => {
        for (const minutes of [45, 60, 75, 90, 120, 180, 240]) {
            for (let count = 1; count <= 8; count++) {
                for (const phone of [false, true]) {
                    const height = sessionHeightPx(minutes);
                    const withWalkIn = fitSessionBoxes(
                        height,
                        count,
                        true,
                        phone,
                    );
                    const without = fitSessionBoxes(
                        height,
                        count,
                        false,
                        phone,
                    );

                    // D-378 (a): ponsel juga — walk-in tidak pernah mengurangi kotak (dulu D-375 boleh melipat).
                    expect(withWalkIn.showLabel).toBe(without.showLabel);
                    expect(withWalkIn.visibleCount).toBe(without.visibleCount);
                    expect(withWalkIn.showLabel).toBe(
                        height - 8 >= 16 + 4 + (phone ? 44 : 32),
                    );
                }
            }
        }
    });

    it('tinggi yang dipakai (kepala, kotak, "+N" di bawah, slot) tidak pernah melebihi pita', () => {
        for (const minutes of [30, 45, 60, 90, 120, 180, 240]) {
            for (let count = 0; count <= 10; count++) {
                for (const walkIn of [false, true]) {
                    for (const phone of [false, true]) {
                        const height = sessionHeightPx(minutes);
                        const fit = fitSessionBoxes(
                            height,
                            count,
                            walkIn,
                            phone,
                        );

                        // Ringkasan D-372/D-375 punya ukuran sendiri (40px), diuji di blok D-372.
                        if (fit.singleControl || fit.summaryOnly) {
                            continue;
                        }

                        const units = [
                            ...(fit.showLabel ? [16] : []),
                            ...Array<number>(fit.visibleCount).fill(
                                phone ? 44 : 32,
                            ),
                            ...(fit.chip !== null && fit.chipPlace === 'below'
                                ? [phone ? 44 : 16]
                                : []),
                            ...(fit.showRegister ? [phone ? 44 : 24] : []),
                        ];
                        const used =
                            units.reduce((sum, unit) => sum + unit, 0) +
                            4 * Math.max(units.length - 1, 0);

                        expect(used).toBeLessThanOrEqual(height - 8);
                    }
                }
            }
        }
    });

    it('"+N" di bawah hanya bila barisnya muat; di kepala hanya bila kepala tampil (desktop); sebaris hanya tanpa kepala atau di ponsel', () => {
        for (const minutes of [30, 45, 60, 90, 120, 180, 240]) {
            for (let count = 1; count <= 10; count++) {
                for (const phone of [false, true]) {
                    const fit = fitSessionBoxes(
                        sessionHeightPx(minutes),
                        count,
                        false,
                        phone,
                    );

                    if (fit.chip?.kind !== 'more') {
                        continue;
                    }

                    if (fit.chipPlace === 'head') {
                        expect(fit.showLabel).toBe(true);
                        expect(fit.spareHeight).toBeLessThan(4 + 16);
                    }

                    if (fit.chipPlace === 'head') {
                        expect(phone).toBe(false);
                    }

                    if (fit.chipPlace === 'inline') {
                        expect(!fit.showLabel || phone).toBe(true);
                    }
                }
            }
        }
    });

    it('jalur walk-in: desktop tepat satu (slot XOR tombol teks); ponsel paling banyak satu, tanpa "Daftarkan" di sesi berpasien (D-378 (a))', () => {
        for (const minutes of [15, 20, 25, 30, 45, 55, 60, 90, 120, 180, 240]) {
            for (let count = 0; count <= 8; count++) {
                for (const phone of [false, true]) {
                    expectWalkInPath(
                        fitSessionBoxes(
                            sessionHeightPx(minutes),
                            count,
                            true,
                            phone,
                        ),
                        count,
                        phone,
                    );
                }
            }
        }
    });

    it('tanpa walk-in tidak pernah ada slot; pendaftaran tersembunyi selalu terhitung di tombol teks', () => {
        for (const minutes of [15, 20, 30, 60, 180]) {
            for (let count = 0; count <= 8; count++) {
                for (const phone of [false, true]) {
                    const fit = fitSessionBoxes(
                        sessionHeightPx(minutes),
                        count,
                        false,
                        phone,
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
        }
    });

    it('pita ≥ padding + kotak dengan pendaftaran selalu menampilkan minimal 1 kotak', () => {
        for (const minutes of [30, 45, 60, 180]) {
            for (let count = 1; count <= 8; count++) {
                for (const walkIn of [false, true]) {
                    expect(
                        fitSessionBoxes(
                            sessionHeightPx(minutes),
                            count,
                            walkIn,
                            false,
                        ).visibleCount,
                    ).toBeGreaterThanOrEqual(1);
                }
            }
        }
    });
});

// Harapan D-372 (keputusan orchestrator msg_50bdb47600b9 atas usulan K4r2, temuan R4 no. 2 + no. 1): SETIAP sesi yang tampil
// menampilkan jam + kuota. Kepala di atas bila kepala + 1 kotak muat (D-371, sesi ≥ 60px desktop); bila tidak, label kiri
// "16.00 · 5/5" sebaris dengan kotak pertama. Kolom sempit (Week / lajur beririsan, `narrow`): sesi yang kepalanya tidak muat
// tampil label di atas + tombol teks "N pasien" di bawahnya TANPA kotak (kotak ±55px tidak memuat nama, R4 "1 •"), padding
// atas-bawah 2px (2 + 16 + 4 + 16 + 2 = 40). Lebar dihitung lewat `narrow`, bukan hanya tinggi (R4 no. 1).
describe('fitSessionBoxes — label jam + kuota di setiap sesi (D-372)', () => {
    it.each([
        // [menit, pendaftaran, walk-in, desktop sempit, ponsel sempit]
        [
            30,
            1,
            false,
            'label + 1 pasien di bawah',
            'label + 1 pasien di bawah',
        ],
        [30, 3, true, 'label + 3 pasien di bawah', 'label + 3 pasien di bawah'],
        [
            30,
            0,
            true,
            'label kiri + Daftarkan di kepala',
            'label kiri + Daftarkan sebaris',
        ],
        [30, 0, false, 'label', 'label'],
        [
            45,
            3,
            false,
            'label + 1 kotak + +2 di kepala',
            'label + 3 pasien di bawah',
        ],
        [
            60,
            2,
            false,
            'label + 1 kotak + +1 di bawah',
            'label + 1 kotak + +1 sebaris',
        ],
    ])(
        'kolom sempit: %i menit, %i pendaftaran, walk-in %s: desktop "%s", ponsel "%s"',
        (minutes, count, walkIn, desktop, phone) => {
            const height = sessionHeightPx(minutes);

            expect(
                summary(fitSessionBoxes(height, count, walkIn, false, true)),
            ).toBe(desktop);
            expect(
                summary(fitSessionBoxes(height, count, walkIn, true, true)),
            ).toBe(phone);
        },
    );

    it('setiap sesi yang tampil menampilkan label (di atas XOR kiri), lebar penuh maupun sempit', () => {
        for (const minutes of [20, 30, 45, 60, 90, 120, 180, 240]) {
            for (let count = 0; count <= 8; count++) {
                for (const walkIn of [false, true]) {
                    for (const phone of [false, true]) {
                        for (const narrow of [false, true]) {
                            const fit = fitSessionBoxes(
                                sessionHeightPx(minutes),
                                count,
                                walkIn,
                                phone,
                                narrow,
                            );

                            expect(fit.showLabel !== fit.sideLabel).toBe(true);
                        }
                    }
                }
            }
        }
    });

    it('ringkasan tanpa kotak hanya di kolom sempit dan hanya bila kepala + 1 kotak tidak muat; muat dalam pita', () => {
        for (const minutes of [30, 45, 60, 90, 180]) {
            for (let count = 1; count <= 8; count++) {
                for (const phone of [false, true]) {
                    const height = sessionHeightPx(minutes);
                    const wide = fitSessionBoxes(height, count, true, phone);
                    const narrow = fitSessionBoxes(
                        height,
                        count,
                        true,
                        phone,
                        true,
                    );

                    // D-375: di ponsel, sesi lebar pun bisa menjadi ringkasan (kotak terakhir dilipat); desktop tidak.
                    if (wide.summaryOnly) {
                        expect(phone).toBe(true);
                        expect(narrow).toEqual(wide);
                        continue;
                    }

                    expect(narrow.summaryOnly).toBe(!wide.showLabel);

                    if (narrow.summaryOnly) {
                        expect(narrow.visibleCount).toBe(0);
                        expect(narrow.chip).toEqual({
                            kind: 'all',
                            total: count,
                        });
                        expect(narrow.chipPlace).toBe('below');
                        expect(2 + 16 + 4 + 16 + 2).toBeLessThanOrEqual(height);
                    } else {
                        expect(narrow).toEqual(wide);
                    }
                }
            }
        }
    });

    it('label kiri hanya bila kepala di atas tidak muat; tombol "Daftarkan" di label hanya desktop', () => {
        for (const minutes of [20, 30, 45, 60, 90, 180]) {
            for (let count = 0; count <= 6; count++) {
                for (const phone of [false, true]) {
                    const fit = fitSessionBoxes(
                        sessionHeightPx(minutes),
                        count,
                        true,
                        phone,
                    );

                    if (fit.sideLabel && fit.chipPlace === 'head') {
                        expect(phone).toBe(false);
                        expect(fit.chip?.kind).toBe('register');
                    }
                }
            }
        }
    });
});

// V5c N10 (ukuran D-371): sisa tinggi di bawah unsur yang tampil, dasar menampilkan teks alasan walk-in.
describe('fitSessionBoxes — sisa ruang (V5c N10, D-371)', () => {
    it('1 jam, 1 pasien tanpa walk-in: kepala + 1 kotak = 52 dari 72 → sisa 20', () => {
        expect(
            fitSessionBoxes(sessionHeightPx(60), 1, false, false).spareHeight,
        ).toBe(20);
    });

    it('1 jam tanpa pendaftaran: kepala 16 dari 72 → sisa 56; 3 jam 1 pasien → 232 − 52 = 180', () => {
        expect(
            fitSessionBoxes(sessionHeightPx(60), 0, false, false).spareHeight,
        ).toBe(56);
        expect(
            fitSessionBoxes(sessionHeightPx(180), 1, false, false).spareHeight,
        ).toBe(180);
    });
});

// D-375 (R4 putaran 2 P2-2, pilihan A) + D-377 (keputusan orchestrator putaran 4): nama kotak tidak pernah di bawah
// NAME_MIN_PX = 48 di lebar mana pun. Lebar kotak diperkirakan deterministik dari lebar lajur terukur dan angka TERUKUR
// (K4r4, browser nyata): lebar teks `text-xs` dari tabel huruf (`estimateTextPx`); tepi kotak 62px + 9px per angka nomor; teks status per status
// (Terdaftar 53, Menunggu 62, Sedang Diperiksa 101, Terlambat 58, Selesai 42, Tidak Hadir 64) + jarak 6; kotak menunggu 58
// (titik) / 68 (pindah jadwal), badge +100 / +114. Urutan lipat D-377, langkah berikut hanya bila sebelumnya tidak cukup:
// (a) "+N lainnya" → "+N"; (b) label kiri jam mulai + kuota (sudah); (c) teks status kotak → sr-only (per kotak);
// (d) kotak terakhir dilipat ke "+N"; (e) bentuk ringkasan. Ringkasan selalu "N pasien" (+ " · Belum disetujui" bila muat).
describe('fitSessionBoxes — urutan lipat lebar (D-375, D-377)', () => {
    const MINUTES = [20, 30, 45, 60, 90, 120, 180, 240];
    const REGISTERED = appointmentNeeds(1, 'registered');
    const IN_SERVICE = appointmentNeeds(3, 'in_service');

    function layout(
        lanePx: number,
        boxes: BoxNeeds[],
        overrides: Partial<SessionWidth> = {},
    ): SessionWidth {
        return {
            lanePx,
            sideLabel: '16.00 · 5/5',
            compact: false,
            showStatus: true,
            boxes,
            pending: 0,
            ...overrides,
        };
    }

    it.each([
        ['09.00–12.00 · 3/5', 101],
        ['09.00–12.00 · 12/20', 115],
        ['Mundur 40 menit', 95],
        ['+4 lainnya', 57],
        ['Daftarkan', 57],
        ['2 pasien · Belum disetujui', 143],
        ['QQ', 24],
    ])('D-1160: taksiran %s dibulatkan sesudah penjumlahan', (text, px) => {
        expect(estimateTextPx(text)).toBe(px);
    });

    it('D-1160: tabel mencakup seluruh huruf label, tombol dan penanda', () => {
        const table: Record<string, number> = JSON.parse(
            readFileSync(
                'resources/js/components/assistant-calendar/text-xs-glyph-px.json',
                'utf8',
            ),
        );
        const texts = [
            ...['WIB', 'WITA', 'WIT'].map((zone) =>
                sessionShortLabel('01.23–04.56 ' + zone, 78, 90),
            ),
            chipText({ kind: 'more', hidden: 4 }),
            chipText({ kind: 'more', hidden: 4 }, true),
            chipText({ kind: 'all', total: 2 }, false, true),
            CALENDAR_TEXT.registerShort,
            delayMarkText(40, 'full'),
            delayMarkText(40, 'minutes'),
            pastHoursMarkText(3, 'full'),
            pastHoursMarkText(3, 'short'),
            pastHoursMarkText(3, 'count'),
        ];
        expect(
            [...new Set(texts.join(''))].filter(
                (letter) => !Object.hasOwn(table, letter),
            ),
        ).toEqual([]);
    });

    it.each([171.8, 172])(
        'D-1160: sesi beririsan dengan lajur %s px mempertahankan kuota dan 40 menit',
        (lanePx) => {
            const width = layout(
                lanePx,
                [
                    REGISTERED,
                    appointmentNeeds(2, 'registered'),
                    appointmentNeeds(3, 'registered'),
                ],
                { sideLabel: '09.00 · 3/5', compact: true, showStatus: false },
            );
            const fit = fitSessionBoxes(
                sessionHeightPx(180),
                3,
                true,
                false,
                true,
                width,
                { minutes: 40, headLabel: '09.00–12.00 · 3/5' },
            );
            expect(fit.showLabel).toBe(true);
            expect(fit.delayMark).toEqual({ startOnly: true, text: 'minutes' });
        },
    );

    it('D-1160: Sri Ayu tetap menampilkan Terdaftar di lajur 251 px selama 30 menit', () => {
        const sri = makeAppointment({
            patient_name: 'Sri Ayu',
            queue_number: 1,
        });
        const width = layout(251, [REGISTERED], { sideLabel: '09.00 · 1/5' });
        const fit = fitSessionBoxes(
            sessionHeightPx(30),
            1,
            true,
            false,
            false,
            width,
        );
        expect(fit.sideLabel).toBe(true);
        expect(fit.cardPx).toHaveLength(1);
        expect(sessionShowsStatus([sri], fit.cardPx, 'full')).toBe(true);
    });

    it('konstanta bernama dari pengukuran', () => {
        expect(NAME_MIN_PX).toBe(48);
        expect(estimateTextPx('16.00 · 5/5')).toBe(61);
        expect(REGISTERED).toEqual({ basePx: 71, statusPx: 59 });
        expect(IN_SERVICE).toEqual({ basePx: 71, statusPx: 107 });
        expect(appointmentNeeds(12, 'completed')).toEqual({
            basePx: 80,
            statusPx: 48,
        });
        expect(pendingNeeds(false)).toEqual({ basePx: 58, statusPx: 100 });
        expect(pendingNeeds(true)).toEqual({ basePx: 68, statusPx: 114 });
    });

    it('ponsel: "Daftarkan" tidak pernah sebaris kotak (D-378 (a): tidak ada sama sekali di sesi berpasien)', () => {
        for (const minutes of MINUTES) {
            for (let count = 1; count <= 8; count++) {
                for (const narrow of [false, true]) {
                    const fit = fitSessionBoxes(
                        sessionHeightPx(minutes),
                        count,
                        true,
                        true,
                        narrow,
                    );

                    expect(fit.chip?.kind).not.toBe('register');
                }
            }
        }
    });

    it('Hari 768 (lajur 273px), sesi 30 menit 5 pasien: BERKOTAK — (a) "+4" ringkas, (c) status kotak itu sr-only', () => {
        const fit = fitSessionBoxes(
            sessionHeightPx(30),
            5,
            false,
            false,
            false,
            layout(273, Array<BoxNeeds>(5).fill(REGISTERED)),
        );

        expect(summary(fit)).toBe('label kiri + 1 kotak + +4 sebaris');
        expect(fit.compactChip).toBe(true);
        expect(fit.cardPx[0] - REGISTERED.basePx).toBeGreaterThanOrEqual(48);
        expect(statusFits(fit.cardPx[0], REGISTERED)).toBe(false);
    });

    it('Hari 1440 (lajur 344px): tanpa lipatan — "+4 lainnya" dan status tampak', () => {
        const fit = fitSessionBoxes(
            sessionHeightPx(30),
            5,
            false,
            false,
            false,
            layout(344, Array<BoxNeeds>(5).fill(REGISTERED)),
        );

        expect(summary(fit)).toBe('label kiri + 1 kotak + +4 sebaris');
        expect(fit.compactChip).toBe(false);
        expect(statusFits(fit.cardPx[0], REGISTERED)).toBe(true);
    });

    // D-390 (keputusan user 3 Des 2026, V1 W1): tombol "+N" sebaris di ponsel selebar minimal 44px (`min-w-11`), jadi aturan
    // muat menghitungnya 44 + jarak 4 = 48px (dulu 24 + 4 = 28px, tidak sama dengan DOM). Desktop tetap 24. Label kiri
    // "16.00 · 5/5" = 61px dari tabel huruf (`estimateTextPx`) + jarak 4 = 65px; padding pita 4px; dasar kotak Terdaftar nomor 1 = 71px.
    describe('tombol "+N" ponsel minimal 44px (D-390)', () => {
        const SIDE_PX = estimateTextPx('16.00 · 5/5') + 4;
        const BAND_PX = 4;
        const registered5 = Array<BoxNeeds>(5).fill(REGISTERED);

        function fit30(lanePx: number, phone: boolean): SessionFit {
            return fitSessionBoxes(
                sessionHeightPx(30),
                5,
                false,
                phone,
                false,
                layout(lanePx, registered5),
            );
        }

        it('ponsel, lajur 245px: 1 kotak + "+4"; lebar kotak = lajur − padding − label kiri − (44 + jarak 4); desktop memakai 24 + 4', () => {
            const phoneFit = fit30(245, true);
            const desktopFit = fit30(245, false);

            expect(summary(phoneFit)).toBe('label kiri + 1 kotak + +4 sebaris');
            expect(phoneFit.cardPx[0]).toBeCloseTo(
                245 - BAND_PX - SIDE_PX - (44 + 4),
            );
            expect(desktopFit.cardPx[0]).toBeCloseTo(
                245 - BAND_PX - SIDE_PX - (24 + 4),
            );
        });

        it('ponsel, lajur 230px: kotak pertama tidak lagi menyisakan nama ≥ 48 dengan "+4" 44px → dilipat ke ringkasan "5 pasien"; desktop tetap 1 kotak + "+4"', () => {
            const phoneFit = fit30(230, true);
            const desktopFit = fit30(230, false);

            expect(phoneFit.summaryOnly).toBe(true);
            expect(phoneFit.visibleCount).toBe(0);
            expect(phoneFit.chip).toEqual({ kind: 'all', total: 5 });
            expect(summary(desktopFit)).toBe(
                'label kiri + 1 kotak + +4 sebaris',
            );
            expect(
                desktopFit.cardPx[0] - REGISTERED.basePx,
            ).toBeGreaterThanOrEqual(NAME_MIN_PX);
        });
    });

    it('(a) sebelum (c): "Sedang Diperiksa" di 1440 cukup dengan "+4" ringkas, status tetap tampak', () => {
        const fit = fitSessionBoxes(
            sessionHeightPx(30),
            5,
            false,
            false,
            false,
            layout(344, [IN_SERVICE, ...Array<BoxNeeds>(4).fill(REGISTERED)]),
        );

        expect(fit.compactChip).toBe(true);
        expect(statusFits(fit.cardPx[0], IN_SERVICE)).toBe(true);
    });

    it('Hari 768, sesi 4 jam: kotak selebar lajur, teks status "Sedang Diperiksa" tampak (nama ≥ 48)', () => {
        const boxes = [
            appointmentNeeds(1, 'late'),
            appointmentNeeds(2, 'completed'),
            IN_SERVICE,
            appointmentNeeds(4, 'waiting'),
            appointmentNeeds(5, 'no_show'),
            appointmentNeeds(6, 'registered'),
        ];
        const fit = fitSessionBoxes(
            sessionHeightPx(240),
            6,
            true,
            false,
            false,
            layout(273, boxes),
        );

        expect(fit.visibleCount).toBe(6);
        fit.cardPx.forEach((cardPx, index) => {
            expect(cardPx).toBe(269);
            expect(statusFits(cardPx, boxes[index])).toBe(true);
        });
    });

    it('(d)/(e): lajur yang tidak memuat nama walau status tersembunyi → lipat; tinggal 0 kotak → ringkasan "N pasien"', () => {
        const fit = fitSessionBoxes(
            sessionHeightPx(30),
            2,
            false,
            false,
            false,
            layout(180, Array<BoxNeeds>(2).fill(REGISTERED)),
        );

        expect(summary(fit)).toBe('label + 2 pasien di bawah');
    });

    it('ringkasan menyebut pending hanya bila "N pasien · Belum disetujui" muat', () => {
        const wide = fitSessionBoxes(
            sessionHeightPx(30),
            2,
            false,
            false,
            true,
            layout(273, [REGISTERED, pendingNeeds(false)], { pending: 1 }),
        );
        const week = fitSessionBoxes(
            sessionHeightPx(30),
            2,
            false,
            false,
            true,
            layout(144, [REGISTERED, pendingNeeds(false)], { pending: 1 }),
        );

        expect(wide.summaryOnly).toBe(true);
        expect(wide.summaryPending).toBe(true);
        expect(week.summaryOnly).toBe(true);
        expect(week.summaryPending).toBe(false);
    });

    it('di setiap lebar lajur setiap kotak tampil menyisakan ≥ 48px nama (status tersembunyi bila perlu); jalur walk-in sesuai D-378 (a); lipatan hanya mengurangi', () => {
        const mixes = [
            Array<BoxNeeds>(8).fill(REGISTERED),
            [
                IN_SERVICE,
                pendingNeeds(true),
                ...Array<BoxNeeds>(6).fill(REGISTERED),
            ],
        ];

        // Langkah 13px: semua ambang lipat (label, "+N", status, kotak) terlewati beberapa kali di 60–420px.
        for (let lanePx = 60; lanePx <= 420; lanePx += 13) {
            for (const minutes of MINUTES) {
                for (let count = 0; count <= 8; count++) {
                    for (const walkIn of [false, true]) {
                        for (const phone of [false, true]) {
                            for (const boxes of mixes) {
                                const height = sessionHeightPx(minutes);
                                const free = fitSessionBoxes(
                                    height,
                                    count,
                                    walkIn,
                                    phone,
                                    lanePx < 200,
                                );
                                const fit = fitSessionBoxes(
                                    height,
                                    count,
                                    walkIn,
                                    phone,
                                    lanePx < 200,
                                    layout(lanePx, boxes.slice(0, count), {
                                        sideLabel: '22.00 WITA · 10/10',
                                    }),
                                );

                                expect(fit.cardPx).toHaveLength(
                                    fit.visibleCount,
                                );
                                fit.cardPx.forEach((cardPx, index) => {
                                    expect(
                                        cardPx - boxes[index].basePx,
                                    ).toBeGreaterThanOrEqual(NAME_MIN_PX);
                                });
                                expect(fit.visibleCount).toBeLessThanOrEqual(
                                    free.visibleCount,
                                );

                                if (walkIn) {
                                    expectWalkInPath(fit, count, phone);
                                }

                                expect(fit.showLabel !== fit.sideLabel).toBe(
                                    true,
                                );
                            }
                        }
                    }
                }
            }
        }
    });

    it('lebar belum diketahui: hanya aturan tinggi, tanpa perkiraan kotak', () => {
        const fit = fitSessionBoxes(sessionHeightPx(30), 5, false, false);

        expect(fit.cardPx).toEqual([]);
        expect(fit.compactChip).toBe(false);
        expect(fit.summaryPending).toBe(false);
    });
});

// Harapan D-378 (keputusan user 3 Des 2026): (a) "Ya, tampilkan kotak nama" — di ponsel kotak pasien selalu tampil dengan nama,
// tombol "Daftarkan" sesi itu tidak ditaruh di kalender; (b) "Ya, seragam per sesi" — bila satu kotak tidak muat teks status, semua
// kotak di sesi itu hanya ikon + titik; (c) dilaksanakan sebagai sumbu Hari dari kolom yang TAMPIL, floor(awal sesi pertama) ..
// ceil(akhir sesi terakhir), tanpa jam tambahan (jawaban orchestrator msg_fdfefccf5cee).
describe('D-378 (a): ponsel menampilkan kotak nama, bukan ringkasan demi "Daftarkan"', () => {
    const REGISTERED = appointmentNeeds(1, 'registered');
    // Lajur Hari 390 terukur K4 (P2.2): 279px.
    const phoneLane = (count: number): SessionWidth => ({
        lanePx: 279,
        sideLabel: '16.00 · 1/5',
        compact: true,
        showStatus: true,
        boxes: Array<BoxNeeds>(count).fill(REGISTERED),
        pending: 0,
    });

    it.each([
        [60, 1, 'label + 1 kotak'],
        [30, 1, 'label kiri + 1 kotak'],
        [90, 2, 'label + 2 kotak'],
    ])(
        'Hari 390, sesi %i menit %i pasien + walk-in: "%s", nama ≥ 48, tanpa tombol',
        (minutes, count, expected) => {
            const fit = fitSessionBoxes(
                sessionHeightPx(minutes),
                count,
                true,
                true,
                false,
                phoneLane(count),
            );

            expect(summary(fit)).toBe(expected);
            expect(fit.summaryOnly).toBe(false);
            expect(fit.chip).toBeNull();
            fit.cardPx.forEach((cardPx) =>
                expect(cardPx - REGISTERED.basePx).toBeGreaterThanOrEqual(
                    NAME_MIN_PX,
                ),
            );
        },
    );

    it('ringkasan tetap dipakai bila tidak ada kotak yang muat (kolom sempit D-372, lajur sempit D-375)', () => {
        // Minggu 30 menit: kolom sempit, kepala + 1 kotak tidak muat.
        expect(
            summary(fitSessionBoxes(sessionHeightPx(30), 1, true, true, true)),
        ).toBe('label + 1 pasien di bawah');

        // Lajur 100px: nama < 48 walau status tersembunyi.
        const fit = fitSessionBoxes(sessionHeightPx(60), 1, true, true, false, {
            ...phoneLane(1),
            lanePx: 100,
        });

        expect(summary(fit)).toBe('label + 1 pasien di bawah');
    });

    it('sesi berpasien dengan kotak tersembunyi tetap punya "+N" (panel daftar sesi berisi "Daftarkan pasien")', () => {
        const fit = fitSessionBoxes(sessionHeightPx(60), 3, true, true);

        expect(fit.chip).toEqual({ kind: 'more', hidden: 2 });
    });

    it('slot "+ Daftarkan" 44px tetap tampil bila muat di sisa ruang', () => {
        expect(
            summary(fitSessionBoxes(sessionHeightPx(180), 3, true, true)),
        ).toBe('label + 3 kotak + slot');
    });

    it('desktop tidak berubah', () => {
        expect(
            summary(fitSessionBoxes(sessionHeightPx(60), 1, true, false)),
        ).toBe('label + 1 kotak + Daftarkan di kepala');
    });
});

describe('D-378 (b): teks status seragam per sesi (sessionShowsStatus)', () => {
    const registered = makeAppointment({ id: 1, queue_number: 1 });
    const inService = makeAppointment({
        id: 2,
        queue_number: 2,
        status: 'in_service',
        status_label: 'Sedang Diperiksa',
    });
    const pending = makePendingAppointment({ id: 3 });
    const reg = appointmentNeeds(1, 'registered');
    const svc = appointmentNeeds(2, 'in_service');

    it('semua kotak muat → teks status tampak di semua kotak', () => {
        const wide = reg.basePx + svc.statusPx + NAME_MIN_PX + 20;

        expect(
            sessionShowsStatus([registered, inService], [wide, wide], 'full'),
        ).toBe(true);
    });

    it('satu kotak tidak muat (mis. kotak pertama sebelah label kiri) → tidak satu pun', () => {
        // Kotak 2 ("Sedang Diperiksa") muat; kotak 1 tidak muat "Terdaftar".
        const narrowFirst = reg.basePx + reg.statusPx + NAME_MIN_PX - 1;
        const wide = svc.basePx + svc.statusPx + NAME_MIN_PX;

        expect(statusFits(wide, svc)).toBe(true);
        expect(
            sessionShowsStatus(
                [registered, inService],
                [narrowFirst, wide],
                'full',
            ),
        ).toBe(false);
    });

    it('kotak menunggu ikut diseragamkan: badge hanya bila semua kotak sesi menampilkan status', () => {
        const badgeFits = pendingNeeds(false).basePx + 100 + NAME_MIN_PX;
        const regTight = reg.basePx + reg.statusPx + NAME_MIN_PX - 1;

        expect(sessionShowsStatus([pending], [badgeFits], 'narrow')).toBe(true);
        expect(
            sessionShowsStatus(
                [registered, pending],
                [regTight, badgeFits],
                'full',
            ),
        ).toBe(false);
        // Varian sempit: kotak biasa selalu tanpa teks status → kotak menunggu di sesi itu juga tanpa badge.
        expect(
            sessionShowsStatus([registered, pending], [500, 500], 'narrow'),
        ).toBe(false);
    });

    it('lebar belum diketahui: tampak di varian penuh; varian tiny tidak pernah', () => {
        expect(sessionShowsStatus([registered, pending], [], 'full')).toBe(
            true,
        );
        expect(sessionShowsStatus([pending], [], 'tiny')).toBe(false);
    });
});

describe('D-378 (c): sumbu Hari dari kolom yang tampil (dayAxis)', () => {
    const SERVER = { start_hour: 8, end_hour: 17 };

    it('floor(awal sesi pertama) .. ceil(akhir sesi terakhir), tanpa jam tambahan', () => {
        const column = makeColumn({
            sessions: [
                makeSession({ id: 1, start_minute: 990, end_minute: 1050 }),
                makeSession({ id: 2, start_minute: 1080, end_minute: 1110 }),
            ],
        });

        // 16.30–17.30 dan 18.00–18.30 → 16.00–19.00.
        expect(dayAxis([column], SERVER)).toEqual({
            start_hour: 16,
            end_hour: 19,
        });
    });

    it('semua kolom yang tampil, termasuk sesi kosong (tersembunyi saat diam, D-328)', () => {
        const columns = [
            makeColumn({
                key: 'a',
                sessions: [
                    makeSession({
                        id: 1,
                        start_minute: 540,
                        end_minute: 600,
                        appointments: [],
                    }),
                ],
            }),
            makeColumn({
                key: 'b',
                sessions: [
                    makeSession({
                        id: 2,
                        start_minute: 780,
                        end_minute: 1260,
                        appointments: [makeAppointment()],
                    }),
                ],
            }),
        ];

        expect(dayAxis(columns, SERVER)).toEqual({
            start_hour: 9,
            end_hour: 21,
        });
    });

    it('ponsel satu dokter: sumbu mengikuti kolom yang tampil, bukan dokter lain dari server', () => {
        const shown = makeColumn({
            sessions: [makeSession({ start_minute: 780, end_minute: 840 })],
        });

        expect(dayAxis([shown], { start_hour: 7, end_hour: 22 })).toEqual({
            start_hour: 13,
            end_hour: 14,
        });
    });

    it('tanpa sesi (semua dokter Cuti / tidak ada sesi): sumbu server tetap', () => {
        const leave = makeColumn({ exceptions: [makeException()] });

        expect(dayAxis([leave], SERVER)).toBe(SERVER);
        expect(dayAxis([], SERVER)).toBe(SERVER);
    });

    it('sesi baru dari polling di luar rentang: sumbu melebar (dihitung ulang dari props)', () => {
        const before = makeColumn({
            sessions: [makeSession({ start_minute: 600, end_minute: 660 })],
        });
        const after = makeColumn({
            sessions: [
                ...before.sessions,
                makeSession({ id: 99, start_minute: 1200, end_minute: 1290 }),
            ],
        });

        expect(dayAxis([before], SERVER)).toEqual({
            start_hour: 10,
            end_hour: 11,
        });
        expect(dayAxis([after], SERVER)).toEqual({
            start_hour: 10,
            end_hour: 22,
        });
    });

    it('dipotong 0–24 dan akhir > awal', () => {
        const column = makeColumn({
            sessions: [makeSession({ start_minute: 0, end_minute: 1440 })],
        });

        expect(dayAxis([column], SERVER)).toEqual({
            start_hour: 0,
            end_hour: 24,
        });
        expect(
            dayAxis(
                [
                    makeColumn({
                        sessions: [
                            makeSession({ start_minute: 600, end_minute: 600 }),
                        ],
                    }),
                ],
                SERVER,
            ),
        ).toEqual({ start_hour: 10, end_hour: 11 });
    });
});

// R5 temuan 2 (keputusan orchestrator, K5 putaran 2; D-379, merujuk D-369/A1 #15): gelembung jam sekarang tidak boleh menimpa
// TEKS label jam. Jarak aman dihitung terhadap kotak teks label (label jam `pt-1` = 4px di bawah garisnya, tinggi `text-xs` 16px;
// label penutup `pb-1` = 4px di atas garis akhir), bukan terhadap garis jam. Gelembung `text-xs` 16px dipusatkan pada menit sekarang.
describe('jam sekarang vs teks label jam sumbu (R5 temuan 2, D-379)', () => {
    const SUMBU = { start_hour: 10, end_hour: 17 };
    /** px menit sekarang dari awal sumbu. */
    const nowPx = (hour: number, minute: number) =>
        sessionHeightPx((hour - SUMBU.start_hour) * 60 + minute);

    it('ukuran mengikuti kelas hour-axis.tsx: pt-1/pb-1 = 4px, text-xs = 16px, gelembung 16px', () => {
        const source = readFileSync(
            'resources/js/components/assistant-calendar/hour-axis.tsx',
            'utf8',
        );

        expect(HOUR_LABEL_OFFSET_PX).toBe(4);
        expect(HOUR_LABEL_HEIGHT_PX).toBe(16);
        expect(NOW_BUBBLE_HALF_PX).toBe(8);
        expect(NOW_LABEL_GAP_PX).toBeGreaterThan(0);
        expect(source).toContain('block px-2 pt-1 text-right text-xs');
        expect(source).toContain('bottom-0 block px-2 pb-1 text-right text-xs');
        expect(source).toContain('rounded-full bg-now-line px-2 text-xs');
    });

    it('kotak teks label: jam biasa 4px di bawah garisnya, label penutup 20px di atas garis akhir', () => {
        expect(hourLabelTopPx(10, SUMBU)).toBe(4);
        expect(hourLabelTopPx(11, SUMBU)).toBe(CALENDAR_HOUR_PX + 4);
        expect(hourLabelTopPx(17, SUMBU)).toBe(7 * CALENDAR_HOUR_PX - 20);
    });

    it.each([0, 5, 12, 14, 16, 18, 21, 22])(
        '%i menit lewat jam bulat: gelembung menimpa teks label → label disembunyikan',
        (minute) => {
            expect(
                nowCoversHourLabel(
                    hourLabelTopPx(11, SUMBU),
                    nowPx(11, minute),
                ),
            ).toBe(true);
        },
    );

    it.each([23, 30, 45])(
        '%i menit lewat jam bulat: gelembung di bawah teks label → label tampak',
        (minute) => {
            expect(
                nowCoversHourLabel(
                    hourLabelTopPx(11, SUMBU),
                    nowPx(11, minute),
                ),
            ).toBe(false);
        },
    );

    it('5 menit SEBELUM jam bulat: gelembung di atas garis, teks label (di bawah garis) tetap tampak', () => {
        expect(
            nowCoversHourLabel(hourLabelTopPx(11, SUMBU), nowPx(10, 55)),
        ).toBe(false);
        expect(
            nowCoversHourLabel(hourLabelTopPx(11, SUMBU), nowPx(10, 57)),
        ).toBe(true);
    });

    it('label penutup (teks di atas garis akhir): ditimpa 0–22 menit SEBELUM jam akhir, tidak 23 menit sebelumnya', () => {
        const closing = hourLabelTopPx(17, SUMBU);

        expect(nowCoversHourLabel(closing, nowPx(16, 55))).toBe(true);
        expect(nowCoversHourLabel(closing, nowPx(16, 40))).toBe(true);
        expect(nowCoversHourLabel(closing, nowPx(16, 38))).toBe(true);
        expect(nowCoversHourLabel(closing, nowPx(16, 37))).toBe(false);
    });
});

// Harapan D-717 (08-assistant-calendar/spec.md §7) dan domains/08-assistant-calendar/ui-calendar-grid.md §3.1: penanda jadwal mundur di pita memakai baris label yang
// ada tanpa mengubah tinggi pita dan banyak kotak pasien. Urutan lipat, berhenti di bentuk pertama yang muat dalam lebar label: (1) label + ikon + "Mundur N menit",
// (2) label + ikon + "N menit", (3) jam mulai + kuota + ikon + "N menit", (4) jam mulai + kuota + ikon saja. Lebar memakai lebar teks `text-xs` dari tabel huruf
// (`estimateTextPx`) dan ikon `size-3` 12px (design/02-design-tokens-ukuran.md §7.4) dengan jarak `gap-1` 4px; padding pita 4px.
describe('penanda jadwal mundur di pita (D-717)', () => {
    const REGISTERED = appointmentNeeds(1, 'registered');
    const ICON_PX = 12;
    const GAP = 4;
    const BAND_PADDING = 4;
    const HEAD = '09.00–12.00 · 12/20';
    const START = '09.00 · 12/20';
    const THREE_HOURS = sessionHeightPx(180);

    function lane(
        lanePx: number,
        overrides: Partial<SessionWidth> = {},
    ): SessionWidth {
        return {
            lanePx,
            sideLabel: START,
            compact: false,
            showStatus: true,
            boxes: [REGISTERED, REGISTERED],
            pending: 0,
            ...overrides,
        };
    }

    const delayOf = (minutes: number, headLabel = HEAD) => ({
        minutes,
        headLabel,
    });

    /** Lebar yang dibutuhkan label + ikon + teks penanda (teks `null` = ikon saja). */
    function needed(label: string, markText: string | null): number {
        return (
            estimateTextPx(label) +
            GAP +
            ICON_PX +
            (markText === null ? 0 : GAP + estimateTextPx(markText))
        );
    }

    /** Lebar lajur dengan ruang label tepat cukup, dan 1px di bawahnya. */
    const exactLane = (px: number) => Math.ceil(px) + BAND_PADDING;
    const oneBelowLane = (px: number) => Math.ceil(px) + BAND_PADDING - 1;

    function fitHead(lanePx: number, minutes = 40, headLabel = HEAD) {
        return fitSessionBoxes(
            THREE_HOURS,
            2,
            false,
            false,
            false,
            lane(lanePx),
            delayOf(minutes, headLabel),
        );
    }

    it('tanpa jadwal mundur tidak ada penanda', () => {
        expect(
            fitSessionBoxes(THREE_HOURS, 2, false, false, false, lane(344))
                .delayMark,
        ).toBeNull();
    });

    it('lebar belum diketahui: bentuk penuh "Mundur N menit"', () => {
        expect(
            fitSessionBoxes(
                THREE_HOURS,
                2,
                false,
                false,
                false,
                null,
                delayOf(40),
            ).delayMark,
        ).toEqual({ startOnly: false, text: 'full' });
    });

    it.each([
        [5, 'Mundur 5 menit', '5 menit'],
        [40, 'Mundur 40 menit', '40 menit'],
        [180, 'Mundur 180 menit', '180 menit'],
    ])(
        'tiap bentuk lipat tepat di batasnya dan 1px di bawahnya (%i menit)',
        (minutes, full, short) => {
            const forms = [
                [needed(HEAD, full), { startOnly: false, text: 'full' }],
                [needed(HEAD, short), { startOnly: false, text: 'minutes' }],
                [needed(START, short), { startOnly: true, text: 'minutes' }],
                [needed(START, null), { startOnly: true, text: 'icon' }],
            ] as const;

            forms.forEach(([px, form], index) => {
                expect(fitHead(exactLane(px), minutes).delayMark).toEqual(form);

                // 1px di bawah batas: bentuk berikutnya; di bawah bentuk terakhir tetap ikon saja (kuota tidak pernah disembunyikan).
                expect(fitHead(oneBelowLane(px), minutes).delayMark).toEqual(
                    forms[Math.min(index + 1, forms.length - 1)][1],
                );
            });
        },
    );

    it('Minggu 1440 (kolom 141px) kuota 12/20: "40 menit" tidak muat, ikon saja', () => {
        expect(fitHead(141).delayMark).toEqual({
            startOnly: true,
            text: 'icon',
        });
    });

    it('dua sesi beririsan (lajur 70px): ikon saja', () => {
        expect(fitHead(70).delayMark).toEqual({
            startOnly: true,
            text: 'icon',
        });
    });

    it('bentuk tidak pernah menyempit saat lajur melebar', () => {
        const rank = ['icon', 'minutes', 'full'] as const;
        const score = (mark: SessionFit['delayMark']): number =>
            mark === null
                ? -1
                : rank.indexOf(mark.text) * 2 + (mark.startOnly ? 0 : 1);

        for (const minutes of [5, 40, 180]) {
            let previous = -1;

            for (let px = 60; px <= 400; px += 1) {
                const current = score(fitHead(px, minutes).delayMark);

                expect(current).toBeGreaterThanOrEqual(previous);
                previous = current;
            }
        }
    });

    it('di mode kepala, jadwal mundur tidak mengubah kotak, tombol teks, tinggi, atau lebar kotak', () => {
        for (const minutes of [30, 60, 90, 120, 180, 240]) {
            for (let count = 0; count <= 8; count++) {
                for (const lanePx of [70, 141, 273, 344, 500]) {
                    for (const phone of [false, true]) {
                        const width = lane(lanePx, {
                            boxes: Array<BoxNeeds>(count).fill(REGISTERED),
                        });
                        const args = [
                            sessionHeightPx(minutes),
                            count,
                            true,
                            phone,
                            lanePx < 200,
                            width,
                        ] as const;
                        const without = fitSessionBoxes(...args);
                        const withDelay = fitSessionBoxes(...args, delayOf(40));

                        expect(withDelay.showLabel).toBe(without.showLabel);
                        expect(withDelay.sideLabel).toBe(without.sideLabel);

                        if (without.showLabel) {
                            expect({ ...withDelay, delayMark: null }).toEqual(
                                without,
                            );
                        }
                    }
                }
            }
        }
    });

    describe('label kiri (kepala tidak muat): baris kedua di bawah label', () => {
        // Label kiri pendek supaya baris "180 menit" (ikon + teks) lebih lebar dari label dan benar-benar melebarkan sel.
        const SIDE = '09.00 · 5/5';
        const ONE = [REGISTERED];
        const FIFTY_PX = 50;

        function fitSide(lanePx: number, minutes = 180) {
            return fitSessionBoxes(
                FIFTY_PX,
                1,
                false,
                false,
                false,
                lane(lanePx, {
                    sideLabel: SIDE,
                    boxes: ONE,
                    showStatus: false,
                }),
                delayOf(minutes, '09.00–09.30 · 5/5'),
            );
        }

        /** Lajur terkecil agar nama kotak tetap ≥ NAME_MIN_PX dengan sel label selebar `cellPx`. */
        const minLane = (cellPx: number) =>
            Math.ceil(
                BAND_PADDING + cellPx + GAP + REGISTERED.basePx + NAME_MIN_PX,
            );
        const cellMinutes = Math.max(
            estimateTextPx(SIDE),
            ICON_PX + GAP + estimateTextPx('180 menit'),
        );
        const cellIcon = Math.max(estimateTextPx(SIDE), ICON_PX);

        it('label kiri dipakai (bukan kepala) dan baris kedua "N menit" bila muat', () => {
            const fit = fitSide(minLane(cellMinutes));

            expect(fit.sideLabel).toBe(true);
            expect(fit.visibleCount).toBe(1);
            expect(fit.delayMark).toEqual({
                startOnly: false,
                text: 'minutes',
            });
        });

        it('1px di bawah batas: ikon saja, kotak tidak hilang, nama tetap ≥ 48', () => {
            const fit = fitSide(minLane(cellMinutes) - 1);

            expect(fit.visibleCount).toBe(1);
            expect(fit.delayMark).toEqual({ startOnly: false, text: 'icon' });
            expect(fit.cardPx[0] - REGISTERED.basePx).toBeGreaterThanOrEqual(
                NAME_MIN_PX,
            );
        });

        it('lebih sempit dari batas ikon: kotak dilipat menjadi ringkasan, nama tidak pernah di bawah 48', () => {
            const fit = fitSide(minLane(cellIcon) - 1);

            expect(fit.summaryOnly).toBe(true);
            expect(fit.visibleCount).toBe(0);
        });

        it('tanpa lebar terukur: baris kedua "N menit"', () => {
            const fit = fitSessionBoxes(
                FIFTY_PX,
                1,
                false,
                false,
                false,
                null,
                delayOf(40, '09.00–09.30 · 5/5'),
            );

            expect(fit.sideLabel).toBe(true);
            expect(fit.delayMark).toEqual({
                startOnly: false,
                text: 'minutes',
            });
        });
    });

    it('pita terlalu pendek untuk kotak (hanya label kiri + tombol teks): ikon di baris label, jam mulai + kuota tetap tampil', () => {
        const fit = fitSessionBoxes(
            sessionHeightPx(20),
            3,
            false,
            false,
            false,
            lane(344),
            delayOf(40),
        );

        expect(fit.sideLabel).toBe(true);
        expect(fit.visibleCount).toBe(0);
        expect(fit.delayMark).toEqual({ startOnly: true, text: 'icon' });
    });
});

// Harapan D-783 (domains/08-assistant-calendar/spec.md §7) dan domains/08-assistant-calendar/ui-calendar-grid.md §3.1: penanda "Melewati jam praktik"
// memakai baris label yang sama dengan penanda jadwal mundur (ikon `TimerOff` 12px + teks 12px/500). Urutan lipat kepala, hanya lewat jam:
// label penuh + kalimat → label penuh + "N belum dilayani" → jam mulai + "N belum dilayani" → jam mulai + "N" → jam mulai + ikon. Keduanya:
// label penuh + "40 menit" + "N belum dilayani" → jam mulai + "40 menit" + "N" → jam mulai + dua ikon → jam mulai + ikon lewat saja. Lebar =
// label + tiap penanda (jarak 4 + ikon 12 + jarak 4 + teks). Penanda kepala tidak mengubah tinggi, kotak, tombol teks, atau pilihan kepala/label kiri.
describe('penanda melewati jam praktik di pita (D-783)', () => {
    const REGISTERED = appointmentNeeds(1, 'registered');
    const ICON_PX = 12;
    const GAP = 4;
    const BAND_PADDING = 4;
    const HEAD = '09.00–12.00 · 12/20';
    const START = '09.00 · 12/20';
    const THREE_HOURS = sessionHeightPx(180);

    function lane(
        lanePx: number,
        overrides: Partial<SessionWidth> = {},
    ): SessionWidth {
        return {
            lanePx,
            sideLabel: START,
            compact: false,
            showStatus: true,
            boxes: [REGISTERED, REGISTERED],
            pending: 0,
            ...overrides,
        };
    }

    const delayOf = (minutes: number, headLabel = HEAD) => ({
        minutes,
        headLabel,
    });
    const pastOf = (count: number, headLabel = HEAD) => ({
        count,
        headLabel,
    });
    const sentence = (count: number) =>
        `Melewati jam praktik, ${count} pasien belum dilayani`;
    const short = (count: number) => `${count} belum dilayani`;

    /** Lebar label + setiap penanda (teks `null` = ikon saja). */
    function needed(label: string, ...marks: (string | null)[]): number {
        return marks.reduce(
            (sum, text) =>
                sum +
                GAP +
                ICON_PX +
                (text === null ? 0 : GAP + estimateTextPx(text)),
            estimateTextPx(label),
        );
    }

    const exactLane = (px: number) => Math.ceil(px) + BAND_PADDING;
    const oneBelowLane = (px: number) => Math.ceil(px) + BAND_PADDING - 1;

    function fitHead(
        lanePx: number | null,
        count: number,
        minutes: number | null = null,
    ) {
        return fitSessionBoxes(
            THREE_HOURS,
            2,
            false,
            false,
            false,
            lanePx === null ? null : lane(lanePx),
            minutes === null ? null : delayOf(minutes),
            pastOf(count),
        );
    }

    const marks = (fit: SessionFit) => ({
        delay: fit.delayMark,
        past: fit.pastHoursMark,
    });

    it('G1: tanpa lewat jam praktik tidak ada penanda; sesi hanya jadwal mundur sama persis seperti sebelumnya (60–400px)', () => {
        expect(
            fitSessionBoxes(THREE_HOURS, 2, false, false, false, lane(344))
                .pastHoursMark,
        ).toBeNull();

        for (let px = 60; px <= 400; px += 1) {
            const args = [
                THREE_HOURS,
                2,
                false,
                false,
                false,
                lane(px),
                delayOf(40),
            ] as const;
            const delayOnly = fitSessionBoxes(...args);

            expect(fitSessionBoxes(...args, null)).toEqual(delayOnly);
            expect(delayOnly.pastHoursMark).toBeNull();
        }
    });

    it('G2: lebar belum diketahui — kepala langkah 1 (hanya lewat: kalimat penuh; keduanya: "40 menit" + "N belum dilayani"), label kiri bentuk pertama', () => {
        expect(marks(fitHead(null, 3))).toEqual({
            delay: null,
            past: { startOnly: false, text: 'full' },
        });
        expect(marks(fitHead(null, 3, 40))).toEqual({
            delay: { startOnly: false, text: 'minutes' },
            past: { startOnly: false, text: 'short' },
        });

        const side = (minutes: number | null) =>
            fitSessionBoxes(
                50,
                1,
                false,
                false,
                false,
                null,
                minutes === null ? null : delayOf(minutes, '09.00–09.30 · 5/5'),
                pastOf(3, '09.00–09.30 · 5/5'),
            );

        expect(side(null).sideLabel).toBe(true);
        expect(marks(side(null))).toEqual({
            delay: null,
            past: { startOnly: false, text: 'count' },
        });
        expect(marks(side(40))).toEqual({
            delay: { startOnly: false, text: 'minutes' },
            past: { startOnly: false, text: 'count' },
        });
    });

    it.each([3, 12, 120])(
        'G3: hanya lewat jam praktik (N = %i) — tiap bentuk tepat di batasnya dan 1px di bawahnya',
        (count) => {
            const forms = [
                [
                    needed(HEAD, sentence(count)),
                    { startOnly: false, text: 'full' },
                ],
                [
                    needed(HEAD, short(count)),
                    { startOnly: false, text: 'short' },
                ],
                [
                    needed(START, short(count)),
                    { startOnly: true, text: 'short' },
                ],
                [
                    needed(START, String(count)),
                    { startOnly: true, text: 'count' },
                ],
                [needed(START, null), { startOnly: true, text: 'icon' }],
            ] as const;

            forms.forEach(([px, form], index) => {
                expect(marks(fitHead(exactLane(px), count))).toEqual({
                    delay: null,
                    past: form,
                });
                // 1px di bawah batas: bentuk berikutnya; di bawah bentuk terakhir tetap ikon saja (jam mulai + kuota tidak pernah disembunyikan).
                expect(marks(fitHead(oneBelowLane(px), count))).toEqual({
                    delay: null,
                    past: forms[Math.min(index + 1, forms.length - 1)][1],
                });
            });
        },
    );

    it.each([
        [5, 3],
        [5, 12],
        [40, 3],
        [40, 12],
        [180, 3],
        [180, 12],
    ])(
        'G4: keduanya (%i menit, N = %i) — tiap langkah tepat di batasnya dan 1px di bawahnya; ikon lewat saja hanya bila dua ikon tidak muat',
        (minutes, count) => {
            const forms = [
                [
                    needed(HEAD, `${minutes} menit`, short(count)),
                    {
                        delay: { startOnly: false, text: 'minutes' },
                        past: { startOnly: false, text: 'short' },
                    },
                ],
                [
                    needed(START, `${minutes} menit`, String(count)),
                    {
                        delay: { startOnly: true, text: 'minutes' },
                        past: { startOnly: true, text: 'count' },
                    },
                ],
                [
                    needed(START, null, null),
                    {
                        delay: { startOnly: true, text: 'icon' },
                        past: { startOnly: true, text: 'icon' },
                    },
                ],
                [
                    needed(START, null),
                    { delay: null, past: { startOnly: true, text: 'icon' } },
                ],
            ] as const;

            forms.forEach(([px, form], index) => {
                expect(marks(fitHead(exactLane(px), count, minutes))).toEqual(
                    form,
                );
                expect(
                    marks(fitHead(oneBelowLane(px), count, minutes)),
                ).toEqual(forms[Math.min(index + 1, forms.length - 1)][1]);
            });
        },
    );

    it('G5: bentuk tidak pernah menyempit saat lajur melebar (hanya lewat dan keduanya)', () => {
        const pastRank = ['icon', 'count', 'short', 'full'] as const;
        const delayRank = ['icon', 'minutes', 'full'] as const;
        const score = (fit: SessionFit): number => {
            const past = fit.pastHoursMark;
            const delay = fit.delayMark;

            return (
                (past === null ? -1 : pastRank.indexOf(past.text)) * 10 +
                (delay === null ? -1 : delayRank.indexOf(delay.text)) * 2 +
                (past?.startOnly === false ? 1 : 0)
            );
        };

        for (const minutes of [null, 5, 40, 180]) {
            for (const count of [3, 12, 120]) {
                let previous = -Infinity;

                for (let px = 60; px <= 500; px += 1) {
                    const current = score(fitHead(px, count, minutes));

                    expect(current).toBeGreaterThanOrEqual(previous);
                    previous = current;
                }
            }
        }
    });

    it('G6: di mode kepala, penanda tidak mengubah kotak, tombol teks, tinggi, lebar kotak, atau pilihan kepala/label kiri', () => {
        for (const minutes of [30, 60, 90, 120, 180, 240]) {
            for (let count = 0; count <= 8; count++) {
                for (const lanePx of [70, 141, 273, 344, 500]) {
                    for (const phone of [false, true]) {
                        const width = lane(lanePx, {
                            boxes: Array<BoxNeeds>(count).fill(REGISTERED),
                        });
                        const args = [
                            sessionHeightPx(minutes),
                            count,
                            true,
                            phone,
                            lanePx < 200,
                            width,
                        ] as const;
                        const without = fitSessionBoxes(...args);

                        for (const delay of [null, delayOf(40)]) {
                            const marked = fitSessionBoxes(
                                ...args,
                                delay,
                                pastOf(3),
                            );

                            expect(marked.showLabel).toBe(without.showLabel);
                            expect(marked.sideLabel).toBe(without.sideLabel);

                            if (without.showLabel) {
                                expect({
                                    ...marked,
                                    delayMark: null,
                                    pastHoursMark: null,
                                }).toEqual(without);
                                expect(marked.pastHoursMark).not.toBeNull();
                            }
                        }
                    }
                }
            }
        }
    });

    describe('G7: label kiri berkotak — penanda di baris kedua, sel ikut melebar, nama kotak tetap ≥ 48', () => {
        const SIDE = '09.00 · 5/5';
        const ONE = [REGISTERED];
        const FIFTY_PX = 50;

        function fitSide(lanePx: number, minutes: number | null, count = 3) {
            return fitSessionBoxes(
                FIFTY_PX,
                1,
                false,
                false,
                false,
                lane(lanePx, {
                    sideLabel: SIDE,
                    boxes: ONE,
                    showStatus: false,
                }),
                minutes === null ? null : delayOf(minutes, '09.00–09.30 · 5/5'),
                pastOf(count, '09.00–09.30 · 5/5'),
            );
        }

        const minLane = (cellPx: number) =>
            Math.ceil(
                BAND_PADDING + cellPx + GAP + REGISTERED.basePx + NAME_MIN_PX,
            );
        const markPx = (text: string | null) =>
            ICON_PX + (text === null ? 0 : GAP + estimateTextPx(text));
        const label = estimateTextPx(SIDE);

        it('hanya lewat: baris kedua "N"; jam mulai + kuota lebih lebar dari "N", jadi di bawah batas label kotak dilipat menjadi ringkasan', () => {
            const fit = fitSide(minLane(label), null, 120);

            expect(fit.sideLabel).toBe(true);
            expect(fit.visibleCount).toBe(1);
            expect(marks(fit)).toEqual({
                delay: null,
                past: { startOnly: false, text: 'count' },
            });
            expect(fit.cardPx[0] - REGISTERED.basePx).toBeGreaterThanOrEqual(
                NAME_MIN_PX,
            );
            expect(fitSide(minLane(label) - 1, null, 120).summaryOnly).toBe(
                true,
            );
        });

        it('keduanya: "180 menit" + "N" bila muat, lalu ikon mundur + "N" (1px di bawah), kotak tidak hilang dan nama ≥ 48', () => {
            const rowFull = markPx('180 menit') + GAP + markPx('3');
            const rowIcon = markPx(null) + GAP + markPx('3');
            const full = fitSide(minLane(Math.max(label, rowFull)), 180);

            expect(full.visibleCount).toBe(1);
            expect(marks(full)).toEqual({
                delay: { startOnly: false, text: 'minutes' },
                past: { startOnly: false, text: 'count' },
            });

            const narrower = fitSide(
                minLane(Math.max(label, rowFull)) - 1,
                180,
            );

            expect(narrower.visibleCount).toBe(1);
            expect(marks(narrower)).toEqual({
                delay: { startOnly: false, text: 'icon' },
                past: { startOnly: false, text: 'count' },
            });
            expect(
                narrower.cardPx[0] - REGISTERED.basePx,
            ).toBeGreaterThanOrEqual(NAME_MIN_PX);
            expect(Math.max(label, rowIcon)).toBe(label);
        });

        it('lebih sempit dari batas label: kotak dilipat menjadi ringkasan, nama tidak pernah di bawah 48', () => {
            const fit = fitSide(minLane(label) - 1, 180);

            expect(fit.summaryOnly).toBe(true);
            expect(fit.visibleCount).toBe(0);
        });
    });

    it('G8: label kiri tanpa kotak (pita terlalu pendek) — ikon saja: lewat, atau mundur + lewat', () => {
        const short20 = (minutes: number | null) =>
            fitSessionBoxes(
                sessionHeightPx(20),
                3,
                false,
                false,
                false,
                lane(344),
                minutes === null ? null : delayOf(minutes),
                pastOf(3),
            );

        expect(short20(null).sideLabel).toBe(true);
        expect(short20(null).visibleCount).toBe(0);
        expect(marks(short20(null))).toEqual({
            delay: null,
            past: { startOnly: true, text: 'icon' },
        });
        expect(marks(short20(40))).toEqual({
            delay: { startOnly: true, text: 'icon' },
            past: { startOnly: true, text: 'icon' },
        });
    });

    it('G9: Minggu 1440 (kolom 141px) kuota 12/20, keduanya: jam mulai + dua ikon; lajur 70px keduanya: ikon lewat saja; lajur 70px hanya lewat: ikon', () => {
        expect(marks(fitHead(141, 3, 40))).toEqual({
            delay: { startOnly: true, text: 'icon' },
            past: { startOnly: true, text: 'icon' },
        });
        expect(marks(fitHead(70, 3, 40))).toEqual({
            delay: null,
            past: { startOnly: true, text: 'icon' },
        });
        expect(marks(fitHead(70, 3))).toEqual({
            delay: null,
            past: { startOnly: true, text: 'icon' },
        });
    });
});
