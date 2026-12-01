import type { CSSProperties } from 'react';
import type {
    CalendarAxis,
    CalendarColumn,
    CalendarException,
    CalendarSession,
} from '@/types/assistant-calendar';

const MINUTES_PER_HOUR = 60;

/** Menit sejak 00.00 → nilai CSS `--slot-*`: menit × tinggi jam (`--slot-hour-height`) ÷ 60 (design/02 §7.4, D-312 U6). */
function minutesToLength(minutes: number): string {
    return `calc(${minutes} * var(--slot-hour-height) / ${MINUTES_PER_HOUR})`;
}

// Tinggi header blok sesi dan kartu pasien DETERMINISTIK per tampilan, dalam satuan skala spasi (1 = `--spacing` = 4px).
// Header: Hari = 15 (60px: baris 1 jam + cabang + Terisi, baris 2 badge satu baris); ringkas (Minggu / lajur sempit) = 22
// (88px: badge boleh turun ke baris kedua yang dicadangkan). Kartu: Hari = 16 (64px, dua baris utuh); ringkas = 29 (116px,
// empat baris: ikon + No., nama, status, chip + RM). Kelas `h-*`/`min-h-*` di `session-block.tsx` dan `appointment-card.tsx`
// memakai angka yang sama (dijaga test), jadi rumus di bawah tidak bergantung pada isi header (berjalan + penuh).
export const HEADER_UNITS = { day: 15, compact: 22 } as const;
export const CARD_UNITS = { day: 16, compact: 29 } as const;
const BLOCK_EXTRA_UNITS = 2.5; // padding isi blok (`p-1` × 2 = 2) + border blok (0,5)

/** Sesi terpendek (menit yang tampil) di semua kolom; null bila tidak ada sesi. */
export function shortestSessionMinutes(
    columns: Pick<CalendarColumn, 'sessions'>[],
): number | null {
    const lengths = columns.flatMap((column) =>
        column.sessions.map(
            (session) => session.end_minute - session.start_minute,
        ),
    );

    return lengths.length === 0 ? null : Math.min(...lengths);
}

/**
 * Skala tinggi per jam tampilan (keputusan USER T1, D-312 U6): `--slot-hour-height` = token `--calendar-hour-height` (96px),
 * diperbesar bila perlu agar sesi TERPENDEK tetap memuat header tetap + satu kartu utuh untuk tampilan itu (Hari 30 menit →
 * 268px/jam; ringkas 428px/jam). Satu skala untuk
 * semua blok, sumbu, dan garis waktu; tanpa tinggi minimum per blok sehingga jam tetap jujur.
 */
export function hourHeightStyle(
    shortestMinutes: number | null,
    compact = false,
): CSSProperties {
    const variant = compact ? 'compact' : 'day';
    const units =
        HEADER_UNITS[variant] + CARD_UNITS[variant] + BLOCK_EXTRA_UNITS;

    return {
        '--slot-hour-height':
            shortestMinutes === null
                ? 'var(--calendar-hour-height)'
                : `max(var(--calendar-hour-height), calc(var(--spacing) * ${units} * ${MINUTES_PER_HOUR} / ${shortestMinutes}))`,
    } as CSSProperties;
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
