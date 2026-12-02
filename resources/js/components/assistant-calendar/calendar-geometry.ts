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

// Ukuran unsur sesi dalam px (D-360, D-371; design/02 §7.4, design/04 §14.4): kepala `h-4`, padding atas+bawah `py-1`, semua
// jarak `gap-1`, kotak `h-8` (ponsel `min-h-11`), tombol teks "+N lainnya" `h-4` (ponsel `h-11`), slot "Daftarkan" minimal
// `h-6` (ponsel `min-h-11`).
const HEAD_PX = 16;
const PADDING_PX = 8;
const GAP_PX = 4;
const BOX_PX = { desktop: 32, phone: 44 } as const;
/** Ponsel: tombol teks di bawah dan slot setinggi target sentuh 44px (`h-11`/`min-h-11`), tidak diperluas menimpa kotak. */
const MORE_PX = { desktop: 16, phone: 44 } as const;
const SLOT_PX = { desktop: 24, phone: 44 } as const;
/** Ringkasan kolom sempit (D-372): padding 2 + label 16 + jarak 4 + tombol teks 16 + padding 2 = 40 (sesi 30 menit). */
const SUMMARY_PX = 40;

// Lebar (D-375, design/02 §7.4, design/04 §14.4): nama kotak tidak pernah di bawah NAME_MIN_PX di lebar mana pun. Perkiraan
// deterministik dari lebar lajur terukur, tanpa mengukur teks: huruf `text-xs` ±5,5px dibulatkan ke 6px.
/** Lebar minimum nama pasien di kotak (semua lebar layar, D-375). */
export const NAME_MIN_PX = 48;
/**
 * Tepi kotak selain nama saat kotak < 16rem (teks status tersembunyi lewat container query): padding 16 + ikon 16 + jarak 8 +
 * nomor ≤ 24 + jarak 8 + titik status 6, dibulatkan ke 80. Kotak ≥ 16rem (256px) memuat teks status terpanjang (±100px) dan
 * tetap menyisakan ≥ 48px nama.
 */
export const BOX_CHROME_PX = 80;
const TEXT_XS_CHAR_PX = 6;
/** Padding kiri-kanan pita (`px-0.5`). */
const BAND_PADDING_PX = 4;
/** Tombol teks sebaris: padding `px-1` 8, lebar minimal 24. */
const CHIP_PADDING_PX = 8;
const CHIP_MIN_PX = 24;

/** Perkiraan lebar teks `text-xs` (px) dari banyak huruf (D-375). */
export function estimateTextPx(text: string): number {
    return text.length * TEXT_XS_CHAR_PX;
}

/**
 * Masukan lebar aturan muat (D-375): lebar lajur terukur (kolom ÷ lajur saat diam), teks label kiri, dan apakah "+N" ringkas.
 * `null` = lebar belum diketahui (render pertama/test tanpa tata letak): hanya aturan tinggi yang berlaku.
 */
export type SessionWidth = {
    lanePx: number;
    sideLabel: string;
    compact: boolean;
};

export type SessionChip =
    | { kind: 'more'; hidden: number }
    | { kind: 'all'; total: number }
    | { kind: 'register' };

/**
 * Letak tombol teks sesi (D-371): `below` = baris sendiri di bawah kotak terakhir, `head` = kanan baris kepala, `inline` =
 * sebaris di kanan kotak (sesi tanpa kepala), `alone` = satu-satunya unsur (pita tidak muat satu kotak).
 */
export type ChipPlace = 'below' | 'head' | 'inline' | 'alone';

/** Hasil aturan muat satu sesi (design/04 §14.4, D-371). */
export type SessionFit = {
    /** Baris kepala "16.00–17.00 · 2/5" di atas kotak pertama. */
    showLabel: boolean;
    /**
     * Label kiri "16.00 · 2/5" sebaris dengan kotak pertama (atau sendiri bila tanpa kotak) saat kepala di atas tidak muat
     * (D-372). Tepat salah satu dari `showLabel`/`sideLabel` benar: setiap sesi yang tampil menyebut jam + kuota.
     */
    sideLabel: boolean;
    /**
     * Kolom sempit, kepala + 1 kotak tidak muat (D-372): label di atas + tombol teks "N pasien" di bawahnya tanpa kotak,
     * padding atas-bawah 2px; ponsel: area sentuh tombol diperluas ke seluruh sesi + 2px (44px).
     */
    summaryOnly: boolean;
    /** Banyak kotak pertama (berantrean lalu menunggu) yang tampil. */
    visibleCount: number;
    /** Slot "Daftarkan" di sisa ruang di bawah kotak (hanya bila walk-in tersedia dan muat). */
    showRegister: boolean;
    /** Tombol teks: "+N lainnya", "N pasien", atau "Daftarkan" (jalur walk-in saat slot tidak muat). */
    chip: SessionChip | null;
    chipPlace: ChipPlace;
    /** Ponsel, pita < 52px: satu baris kontrol setinggi pita tanpa padding atas-bawah. */
    singleControl: boolean;
    /** Sisa tinggi (px) di bawah unsur yang tampil; dasar menampilkan teks alasan walk-in (V5c N10). */
    spareHeight: number;
};

const EMPTY_FIT: SessionFit = {
    showLabel: false,
    sideLabel: false,
    summaryOnly: false,
    visibleCount: 0,
    showRegister: false,
    chip: null,
    chipPlace: 'alone',
    singleControl: false,
    spareHeight: 0,
};

/** Tinggi tumpukan unsur dengan jarak `gap-1` di antaranya. */
function stacked(units: number[]): number {
    return (
        units.reduce((sum, unit) => sum + unit, 0) +
        GAP_PX * Math.max(units.length - 1, 0)
    );
}

/**
 * Aturan muat deterministik sesi tanpa wadah (design/04 §14.4, D-360, D-371, D-372): kepala di atas bila kepala + 1 kotak
 * muat, bila tidak label kiri "16.00 · 5/5" (setiap sesi menyebut jam + kuota, D-372); kotak sebanyak yang muat; kotak
 * tersembunyi menjadi "+N lainnya" di bawah kotak terakhir bila barisnya muat, bila tidak di kanan kepala, bila tanpa kepala
 * (atau di ponsel) sebaris di kanan kotak. Walk-in tanpa kotak tersembunyi: slot "Daftarkan" di sisa ruang bila ≥ jarak +
 * slot (24px, ponsel 44px), bila tidak tombol teks "Daftarkan" di label (desktop; menimpa label saat hover/fokus tanpa
 * memakan lebar, D-372) atau sebaris (ponsel). Pita yang tidak muat satu kotak = label kiri + satu tombol teks. Kolom sempit
 * (`narrow`: Week, lajur beririsan) yang kepala + 1 kotaknya tidak muat = label + "N pasien" tanpa kotak (`summaryOnly`).
 * Pita yang menerima walk-in selalu punya tepat satu jalur fokus menuju walk-in (slot atau tombol teks).
 */
export function fitSessionBoxes(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
    narrow = false,
    width: SessionWidth | null = null,
): SessionFit {
    let cap = count;

    // Lipatan deterministik (D-375): kotak terakhir menjadi "+N" sampai setiap nama ≥ NAME_MIN_PX; bila kotak tinggal 0,
    // bentuk ringkasan D-372 (label + "N pasien" tanpa kotak, area sentuh seluruh sesi di ponsel).
    for (;;) {
        const fit = fitByHeight(height, count, walkIn, phone, narrow, cap);

        if (fit.visibleCount === 0 || namesFit(fit, phone, width)) {
            return fit;
        }

        if (fit.visibleCount === 1) {
            return summaryFit(count);
        }

        cap = fit.visibleCount - 1;
    }
}

function summaryFit(count: number): SessionFit {
    return {
        ...EMPTY_FIT,
        showLabel: true,
        summaryOnly: true,
        chip: { kind: 'all', total: count },
        chipPlace: 'below',
    };
}

/** Lebar tombol teks sebaris (perkiraan, D-375); "Daftarkan" desktop bertumpuk di label sehingga tidak dihitung. */
function inlineChipPx(fit: SessionFit, compact: boolean): number {
    if (fit.chip === null || fit.chipPlace !== 'inline') {
        return 0;
    }

    let text = 'Daftarkan';

    if (fit.chip.kind === 'more') {
        text = compact ? `+${fit.chip.hidden}` : `+${fit.chip.hidden} lainnya`;
    }

    return (
        Math.max(estimateTextPx(text) + CHIP_PADDING_PX, CHIP_MIN_PX) + GAP_PX
    );
}

/**
 * Setiap kotak yang tampil menyisakan ≥ NAME_MIN_PX untuk nama (D-375). Ponsel: "Daftarkan" tidak pernah sebaris kotak
 * (memotong nama, R4 putaran 2 P2-2); jalur walk-in sesi itu lewat panel daftar sesi ("+N"/"N pasien").
 */
function namesFit(
    fit: SessionFit,
    phone: boolean,
    width: SessionWidth | null,
): boolean {
    if (phone && fit.chip?.kind === 'register' && fit.chipPlace === 'inline') {
        return false;
    }

    if (width === null) {
        return true;
    }

    const row = width.lanePx - BAND_PADDING_PX;
    const side = fit.sideLabel ? estimateTextPx(width.sideLabel) + GAP_PX : 0;
    const chip = inlineChipPx(fit, width.compact);
    const first = row - side - (fit.visibleCount === 1 ? chip : 0);

    return Math.min(first, row - chip) >= NAME_MIN_PX + BOX_CHROME_PX;
}

function fitByHeight(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
    narrow: boolean,
    cap: number,
): SessionFit {
    const device = phone ? 'phone' : 'desktop';
    const box = BOX_PX[device];
    const more = MORE_PX[device];
    const slotPx = SLOT_PX[device];
    const available = height - PADDING_PX;
    const headFits = stacked([HEAD_PX, box]) <= available;
    // Tombol teks "Daftarkan" di label (kepala atau label kiri) hanya desktop; ponsel sebaris setinggi 44px.
    const registerPlace: ChipPlace = phone ? 'inline' : 'head';

    if (count > 0 && !headFits && narrow && SUMMARY_PX <= height) {
        return summaryFit(count);
    }

    if (phone && available < box) {
        return singleControlFit(count, walkIn);
    }

    if (count === 0) {
        return emptyFit(available, walkIn, slotPx, registerPlace);
    }

    if (available < box) {
        return {
            ...EMPTY_FIT,
            sideLabel: true,
            chip: { kind: 'all', total: count },
        };
    }

    const showLabel = headFits;
    const head = showLabel ? [HEAD_PX] : [];
    let visible = 1;

    while (
        visible < Math.min(count, cap) &&
        stacked([...head, ...Array<number>(visible + 1).fill(box)]) <= available
    ) {
        visible++;
    }

    const used = [...head, ...Array<number>(visible).fill(box)];
    const spare = available - stacked(used);

    if (visible < count) {
        const below = stacked([...used, more]) <= available;
        // Ponsel tidak memakai kepala untuk "+N" (baris 16px tidak bisa 44px): sebaris di kanan kotak setinggi kotak.
        const sideways: ChipPlace = showLabel && !phone ? 'head' : 'inline';

        return {
            ...EMPTY_FIT,
            showLabel,
            sideLabel: !showLabel,
            visibleCount: visible,
            chip: { kind: 'more', hidden: count - visible },
            chipPlace: below ? 'below' : sideways,
            spareHeight: below ? spare - GAP_PX - more : spare,
        };
    }

    const slot = walkIn && spare >= GAP_PX + slotPx;

    return {
        ...EMPTY_FIT,
        showLabel,
        sideLabel: !showLabel,
        visibleCount: visible,
        showRegister: slot,
        chip: walkIn && !slot ? { kind: 'register' } : null,
        chipPlace: registerPlace,
        spareHeight: slot ? 0 : spare,
    };
}

/**
 * Sesi tanpa pendaftaran: kepala bila muat; slot "Daftarkan" di bawahnya bila muat; bila tidak label kiri + tombol teks
 * "Daftarkan" (D-372: label jam + kuota tetap tampil).
 */
function emptyFit(
    available: number,
    walkIn: boolean,
    slotPx: number,
    registerPlace: ChipPlace,
): SessionFit {
    if (!walkIn) {
        const showLabel = HEAD_PX <= available;

        return {
            ...EMPTY_FIT,
            showLabel,
            sideLabel: !showLabel,
            spareHeight: Math.max(available - (showLabel ? HEAD_PX : 0), 0),
        };
    }

    if (stacked([HEAD_PX, slotPx]) <= available) {
        return { ...EMPTY_FIT, showLabel: true, showRegister: true };
    }

    return {
        ...EMPTY_FIT,
        sideLabel: true,
        chip: { kind: 'register' },
        chipPlace: registerPlace,
    };
}

/** Ponsel, pita < 52px (30 menit = 40px): satu baris setinggi pita (area sentuh diperluas ke 44px). */
function singleControlFit(count: number, walkIn: boolean): SessionFit {
    if (count === 0) {
        return walkIn
            ? {
                  ...EMPTY_FIT,
                  sideLabel: true,
                  chip: { kind: 'register' },
                  chipPlace: 'inline',
                  singleControl: true,
              }
            : { ...EMPTY_FIT, showLabel: true };
    }

    let chip: SessionChip | null = walkIn ? { kind: 'register' } : null;

    if (count > 1) {
        chip = { kind: 'more', hidden: count - 1 };
    }

    return {
        ...EMPTY_FIT,
        sideLabel: true,
        visibleCount: 1,
        chip,
        chipPlace: 'inline',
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
