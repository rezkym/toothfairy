import type { CSSProperties } from 'react';
import type {
    CalendarAxis,
    CalendarColumn,
    CalendarException,
    CalendarSession,
} from '@/types/assistant-calendar';

const MINUTES_PER_HOUR = 60;

/**
 * Tinggi satu jam dalam px = token `--calendar-hour-height` (`--spacing(20)`, design/02 §7.4, D-314). Hanya untuk aturan muat
 * pita di JS; posisi CSS tetap membaca token lewat `var(…)`. Kesamaan dengan `app.css` dijaga test.
 */
export const CALENDAR_HOUR_PX = 80;

/** Menit → nilai CSS `--slot-*`: menit × `--calendar-hour-height` ÷ 60 (skala tetap, D-314). */
function minutesToLength(minutes: number): string {
    return `calc(${minutes} * var(--calendar-hour-height) / ${MINUTES_PER_HOUR})`;
}

/** Tinggi pita dalam px dari panjang sesi (menit) pada skala tetap. */
export function sessionHeightPx(minutes: number): number {
    return (minutes * CALENDAR_HOUR_PX) / MINUTES_PER_HOUR;
}

// Ukuran unsur pita dalam px (design/02 §7.4, design/04 §14.4): label `h-4`, padding `p-1` atas+bawah, jarak `gap-2`,
// kotak `h-8` (ponsel `min-h-11`), chip `h-6` (ponsel 44px), area "Daftarkan" minimal 24px (`h-6`; ponsel diperluas ke
// 44px lewat pseudo-elemen).
const LABEL_PX = 16;
const PADDING_PX = 8;
const GAP_PX = 8;
const REGISTER_PX = 24;
const BOX_PX = { desktop: 32, phone: 44 } as const;

export type SessionChip =
    | { kind: 'more'; hidden: number }
    | { kind: 'all'; total: number }
    | { kind: 'register' };

/** Hasil aturan muat satu pita (design/04 §14.4; keputusan orchestrator putaran perbaikan B3/C1). */
export type SessionFit = {
    showLabel: boolean;
    /** Banyak kotak pertama (berantrean lalu menunggu) yang tampil. */
    visibleCount: number;
    /** Area "Daftarkan" di sisa ruang di bawah kotak (hanya bila walk-in tersedia dan muat). */
    showRegister: boolean;
    chip: SessionChip | null;
    /** Chip sebaris di kanan kotak terakhir (kotak `flex-1`, chip di kanan). */
    chipInline: boolean;
    /** Ponsel, pita < 52px: satu baris kontrol setinggi pita tanpa padding atas-bawah. */
    singleControl: boolean;
    /** Sisa tinggi (px) di bawah unsur yang tampil; dasar menampilkan teks alasan walk-in (V5c N10). */
    spareHeight: number;
};

const EMPTY_FIT: SessionFit = {
    showLabel: false,
    visibleCount: 0,
    showRegister: false,
    chip: null,
    chipInline: false,
    singleControl: false,
    spareHeight: 0,
};

/** Tinggi tumpukan unsur dengan jarak `gap-2` di antaranya (tanpa padding). */
function stacked(units: number[]): number {
    return (
        units.reduce((sum, unit) => sum + unit, 0) +
        GAP_PX * Math.max(units.length - 1, 0)
    );
}

/** Chip sebaris kotak terakhir: "+N" bila ada yang tersembunyi, selain itu "Daftarkan" (jalur walk-in). */
function inlineChip(count: number, visible: number): SessionChip {
    return count > visible
        ? { kind: 'more', hidden: count - visible }
        : { kind: 'register' };
}

/**
 * Aturan muat deterministik pita sesi (design/04 §14.4, D-313 (ii)/(iii); diubah keputusan orchestrator putaran perbaikan
 * R2/V5 B3 + C1): label tampil bila label + 1 kotak muat; kotak sebanyak yang muat; kelebihan menjadi chip "+N" **sebaris**
 * di kanan kotak terakhir; area "Daftarkan" hanya memakai sisa ruang di bawah kotak (≥24px) dan tidak menggusur label atau
 * kotak, selain itu jalur walk-in lewat chip (teks "Daftarkan"). Chip saja hanya bila pita lebih pendek dari padding + kotak.
 * Pita yang menerima walk-in selalu punya tepat satu jalur fokus menuju walk-in (area "Daftarkan" atau chip).
 */
export function fitSessionBoxes(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
): SessionFit {
    const fit = fitUnits(height, count, walkIn, phone);

    return { ...fit, spareHeight: spareOf(fit, height, phone) };
}

const CHIP_PX = { desktop: 24, phone: 44 } as const;

/** Sisa tinggi pita di bawah label, kotak, area "Daftarkan", dan chip sendiri (chip sebaris tidak menambah tinggi). */
function spareOf(fit: SessionFit, height: number, phone: boolean): number {
    if (fit.singleControl) {
        return 0;
    }

    const box = phone ? BOX_PX.phone : BOX_PX.desktop;
    const units = [
        ...(fit.showLabel ? [LABEL_PX] : []),
        ...Array<number>(fit.visibleCount).fill(box),
        ...(fit.showRegister ? [REGISTER_PX] : []),
        ...(fit.chip !== null && !fit.chipInline
            ? [phone ? CHIP_PX.phone : CHIP_PX.desktop]
            : []),
    ];

    return Math.max(height - PADDING_PX - stacked(units), 0);
}

function fitUnits(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
): SessionFit {
    const box = phone ? BOX_PX.phone : BOX_PX.desktop;
    const available = height - PADDING_PX;

    if (phone && available < box) {
        return singleControlFit(count, walkIn);
    }

    if (count === 0) {
        return emptyFit(available, walkIn);
    }

    if (available < box) {
        return { ...EMPTY_FIT, chip: { kind: 'all', total: count } };
    }

    const showLabel = stacked([LABEL_PX, box]) <= available;
    const head = showLabel ? [LABEL_PX] : [];
    let visible = 1;

    while (
        visible < count &&
        stacked([...head, ...Array<number>(visible + 1).fill(box)]) <= available
    ) {
        visible++;
    }

    const used = [...head, ...Array<number>(visible).fill(box)];
    const register =
        walkIn &&
        visible === count &&
        stacked([...used, REGISTER_PX]) <= available;
    const needsChip = visible < count || (walkIn && !register);

    return {
        ...EMPTY_FIT,
        showLabel,
        visibleCount: visible,
        showRegister: register,
        chip: needsChip ? inlineChip(count, visible) : null,
        chipInline: needsChip,
    };
}

/** Pita tanpa pendaftaran: label bila muat; area "Daftarkan" di bawahnya bila muat (bila tidak, area tanpa label). */
function emptyFit(available: number, walkIn: boolean): SessionFit {
    if (!walkIn) {
        return { ...EMPTY_FIT, showLabel: LABEL_PX <= available };
    }

    if (stacked([LABEL_PX, REGISTER_PX]) <= available) {
        return { ...EMPTY_FIT, showLabel: true, showRegister: true };
    }

    return REGISTER_PX <= available
        ? { ...EMPTY_FIT, showRegister: true }
        : { ...EMPTY_FIT, chip: { kind: 'register' } };
}

/** Ponsel, pita < 52px (30 menit = 40px): satu baris setinggi pita (area sentuh diperluas ke 44px). */
function singleControlFit(count: number, walkIn: boolean): SessionFit {
    if (count === 0) {
        return walkIn
            ? { ...EMPTY_FIT, showRegister: true, singleControl: true }
            : { ...EMPTY_FIT, showLabel: true };
    }

    const needsChip = count > 1 || walkIn;

    return {
        ...EMPTY_FIT,
        visibleCount: 1,
        chip: needsChip ? inlineChip(count, 1) : null,
        chipInline: needsChip,
        singleControl: true,
    };
}

/**
 * Posisi dan tinggi blok (sesi, Tidak tersedia, Cuti, garis waktu sekarang) relatif awal sumbu. Satu-satunya nilai yang
 * boleh lewat `style` di kalender (06-code-style §C2, D-310 butir 10): variabel hasil hitung, dipakai lewat kelas
 * `top-(--slot-top)` dan `h-(--slot-height)`.
 */
export function slotStyle(
    startMinute: number,
    endMinute: number,
    axisStartHour: number,
): CSSProperties {
    const origin = axisStartHour * MINUTES_PER_HOUR;

    return {
        '--slot-top': minutesToLength(startMinute - origin),
        '--slot-height': minutesToLength(endMinute - startMinute),
    } as CSSProperties;
}

/** Tinggi seluruh kolom (jumlah jam sumbu); dipakai pembungkus kolom lewat `--slot-height`. */
export function axisStyle(axis: CalendarAxis): CSSProperties {
    return slotStyle(
        axis.start_hour * MINUTES_PER_HOUR,
        axis.end_hour * MINUTES_PER_HOUR,
        axis.start_hour,
    );
}

export type SessionLane = {
    session: CalendarSession;
    lane: number;
    lanes: number;
};

/**
 * Sesi yang beririsan waktu di satu kolom ditaruh berdampingan (satu lajur per sesi dalam kelompok beririsan); sesi
 * yang tidak beririsan tetap selebar kolom. Urutan hasil = urutan awal sesi, lalu `id`.
 */
export function assignLanes(sessions: CalendarSession[]): SessionLane[] {
    const sorted = [...sessions].sort(
        (a, b) => a.start_minute - b.start_minute || a.id - b.id,
    );
    const result: SessionLane[] = [];
    let cluster: SessionLane[] = [];
    let laneEnds: number[] = [];
    let clusterEnd = -1;

    function closeCluster(): void {
        cluster.forEach((entry) => (entry.lanes = laneEnds.length));
        result.push(...cluster);
        cluster = [];
        laneEnds = [];
    }

    for (const session of sorted) {
        if (cluster.length > 0 && session.start_minute >= clusterEnd) {
            closeCluster();
        }

        let lane = laneEnds.findIndex((end) => end <= session.start_minute);

        if (lane === -1) {
            lane = laneEnds.length;
        }

        laneEnds[lane] = session.end_minute;
        clusterEnd = Math.max(
            cluster.length > 0 ? clusterEnd : -1,
            session.end_minute,
        );
        cluster.push({ session, lane, lanes: 1 });
    }

    closeCluster();

    return result;
}

export type GapKind = 'unavailable' | 'leave' | 'no-session';

/** Satu celah gambar di kolom: ruang di dalam sumbu yang tidak tertutup blok sesi (design/04 §14.6). */
export type ColumnGap = {
    kind: GapKind;
    start_minute: number;
    end_minute: number;
    /** Cuti yang beririsan dengan celah ini (kosong untuk bukan Cuti). */
    exceptions: CalendarException[];
    /** Celah membawa chip teks; Cuti hanya di celah Cuti pertama dari atas. */
    showChip: boolean;
};

type Interval = [number, number];

function mergeIntervals(intervals: Interval[]): Interval[] {
    const merged: Interval[] = [];

    for (const [start, end] of [...intervals].sort((a, b) => a[0] - b[0])) {
        const last = merged[merged.length - 1];

        if (last !== undefined && start <= last[1]) {
            last[1] = Math.max(last[1], end);
        } else {
            merged.push([start, end]);
        }
    }

    return merged;
}

function complement(covered: Interval[], from: number, to: number): Interval[] {
    const gaps: Interval[] = [];
    let cursor = from;

    for (const [start, end] of covered) {
        if (start > cursor) {
            gaps.push([cursor, Math.min(start, to)]);
        }

        cursor = Math.max(cursor, end);
    }

    if (cursor < to) {
        gaps.push([cursor, to]);
    }

    return gaps.filter(([start, end]) => end > start);
}

function clip(start: number, end: number, from: number, to: number): Interval {
    return [Math.max(start, from), Math.min(end, to)];
}

/**
 * Celah gambar sebuah kolom: komplemen blok sesi di dalam sumbu, dibagi menjadi bagian Cuti (beririsan dengan
 * `exceptions`) dan Tidak tersedia. Kolom tanpa sesi dan tanpa Cuti = satu celah "Tidak ada sesi" (design/04 §14.6).
 */
export function columnGaps(
    column: Pick<CalendarColumn, 'sessions' | 'exceptions'>,
    axis: CalendarAxis,
): ColumnGap[] {
    const from = axis.start_hour * MINUTES_PER_HOUR;
    const to = axis.end_hour * MINUTES_PER_HOUR;
    const covered = mergeIntervals(
        column.sessions.map((session) =>
            clip(session.start_minute, session.end_minute, from, to),
        ),
    );
    const leaveIntervals = mergeIntervals(
        column.exceptions
            .map((exception) =>
                clip(exception.start_minute, exception.end_minute, from, to),
            )
            .filter(([start, end]) => end > start),
    );

    if (column.sessions.length === 0 && column.exceptions.length === 0) {
        return [
            {
                kind: 'no-session',
                start_minute: from,
                end_minute: to,
                exceptions: [],
                showChip: true,
            },
        ];
    }

    const gaps: ColumnGap[] = [];
    let leaveChipShown = false;

    for (const [gapStart, gapEnd] of complement(covered, from, to)) {
        for (const piece of splitByLeave(gapStart, gapEnd, leaveIntervals)) {
            const isLeave = piece.kind === 'leave';
            const exceptions = isLeave
                ? column.exceptions.filter(
                      (exception) =>
                          exception.start_minute < piece.end &&
                          exception.end_minute > piece.start,
                  )
                : [];

            gaps.push({
                kind: piece.kind,
                start_minute: piece.start,
                end_minute: piece.end,
                exceptions,
                showChip: !isLeave || !leaveChipShown,
            });
            leaveChipShown ||= isLeave;
        }
    }

    return gaps;
}

type Piece = { kind: 'leave' | 'unavailable'; start: number; end: number };

function splitByLeave(
    start: number,
    end: number,
    leaveIntervals: Interval[],
): Piece[] {
    const pieces: Piece[] = [];
    let cursor = start;

    for (const [leaveStart, leaveEnd] of leaveIntervals) {
        const [from, to] = clip(leaveStart, leaveEnd, start, end);

        if (to <= from) {
            continue;
        }

        if (from > cursor) {
            pieces.push({ kind: 'unavailable', start: cursor, end: from });
        }

        pieces.push({ kind: 'leave', start: from, end: to });
        cursor = to;
    }

    if (cursor < end) {
        pieces.push({ kind: 'unavailable', start: cursor, end });
    }

    return pieces;
}
