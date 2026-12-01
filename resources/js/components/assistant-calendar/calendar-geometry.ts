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
// kotak `h-8` (ponsel `min-h-11`), chip `h-6` (ponsel 44px).
const LABEL_PX = 16;
const PADDING_PX = 8;
const GAP_PX = 8;
const BOX_PX = { desktop: 32, phone: 44 } as const;
const CHIP_PX = { desktop: 24, phone: 44 } as const;

export type SessionChip =
    | { kind: 'more'; hidden: number }
    | { kind: 'all'; total: number }
    | { kind: 'register' };

/** Hasil aturan muat satu pita (design/04 §14.4). */
export type SessionFit = {
    showLabel: boolean;
    /** Banyak kotak pertama (berantrean lalu menunggu) yang tampil. */
    visibleCount: number;
    /** Area "Daftarkan" di pita (hanya bila walk-in tersedia dan muat). */
    showRegister: boolean;
    chip: SessionChip | null;
    /** Ponsel, pita < 52px: satu kontrol setinggi pita tanpa padding atas-bawah. */
    singleControl: boolean;
};

function stackHeight(units: number[]): number {
    return (
        PADDING_PX +
        units.reduce((sum, unit) => sum + unit, 0) +
        GAP_PX * Math.max(units.length - 1, 0)
    );
}

/**
 * Aturan muat deterministik pita sesi (design/04 §14.4, D-313 (ii)/(iii)): dari tinggi pita `height` (px), banyak
 * pendaftaran `count`, ketersediaan walk-in, dan ukuran ponsel. Chip selalu menggantikan area "Daftarkan" bila area itu
 * tidak muat, sehingga pita yang menerima walk-in punya tepat satu jalur fokus menuju walk-in.
 */
export function fitSessionBoxes(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
): SessionFit {
    const box = phone ? BOX_PX.phone : BOX_PX.desktop;
    const chip = phone ? CHIP_PX.phone : CHIP_PX.desktop;
    const boxes = (k: number) => Array<number>(k).fill(box);
    const register = walkIn ? [box] : [];
    const result = (
        showLabel: boolean,
        visibleCount: number,
        withChip: boolean,
    ): SessionFit => ({
        showLabel,
        visibleCount,
        showRegister: walkIn && !withChip,
        chip: withChip ? chipFor(count, visibleCount) : null,
        singleControl: false,
    });

    if (phone && height < PADDING_PX + box) {
        return singleControlFit(count, walkIn);
    }

    if (count === 0 && !walkIn) {
        return result(stackHeight([LABEL_PX]) <= height, 0, false);
    }

    if (stackHeight([LABEL_PX, ...boxes(count), ...register]) <= height) {
        return result(true, count, false);
    }

    if (stackHeight([...boxes(count), ...register]) <= height) {
        return result(false, count, false);
    }

    for (const withLabel of [true, false]) {
        const head = withLabel ? [LABEL_PX] : [];

        for (let k = count; k >= 1; k--) {
            if (stackHeight([...head, ...boxes(k), chip]) <= height) {
                return result(withLabel, k, true);
            }
        }
    }

    return result(false, 0, true);
}

function chipFor(count: number, visible: number): SessionChip {
    if (count - visible === 0) {
        return { kind: 'register' };
    }

    return visible === 0
        ? { kind: 'all', total: count }
        : { kind: 'more', hidden: count - visible };
}

function singleControlFit(count: number, walkIn: boolean): SessionFit {
    const base = {
        showLabel: false,
        visibleCount: 0,
        showRegister: false,
        chip: null,
        singleControl: true,
    };

    if (count === 0 && walkIn) {
        return { ...base, showRegister: true };
    }

    if (count === 0) {
        return { ...base, showLabel: true, singleControl: false };
    }

    if (count === 1 && !walkIn) {
        return { ...base, visibleCount: 1 };
    }

    return { ...base, chip: { kind: 'all', total: count } };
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
