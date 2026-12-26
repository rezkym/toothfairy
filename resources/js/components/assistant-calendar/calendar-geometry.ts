import glyphWidths from '@/components/assistant-calendar/text-xs-glyph-px.json';
import type { CSSProperties } from 'react';
import {
    CALENDAR_TEXT,
    delayMarkText,
    pastHoursMarkText,
} from '@/components/assistant-calendar/calendar-text';
import type {
    DelayMarkText,
    PastHoursMarkText,
} from '@/components/assistant-calendar/calendar-text';
import { spacingPx } from '@/components/assistant-calendar/spacing-px';
import type {
    CalendarAppointmentStatus,
    CalendarAxis,
    CalendarColumn,
    CalendarException,
    CalendarSession,
    CalendarSessionBox,
} from '@/types/assistant-calendar';

/** Varian lebar kotak (domains/08-assistant-calendar/ui-calendar-grid.md §3.4): penuh, sempit (Week/lajur), sangat sempit (< 120px). */
type CardVariant = 'full' | 'narrow' | 'tiny';

const MINUTES_PER_HOUR = 60;

/**
 * Tinggi satu jam dalam px = token `--calendar-hour-height` (`--spacing(20)`, design/02-design-tokens-ukuran.md §7.4, D-314). Hanya untuk aturan muat
 * pita di JS; posisi CSS tetap membaca token lewat `var(…)`. Kesamaan dengan `app.css` dijaga test.
 */
export const CALENDAR_HOUR_PX = spacingPx(20);

/** Menit → nilai CSS `--slot-*`: menit × `--calendar-hour-height` ÷ 60 (skala tetap, D-314). */
function minutesToLength(minutes: number): string {
    return `calc(${minutes} * var(--calendar-hour-height) / ${MINUTES_PER_HOUR})`;
}

/** Tinggi pita dalam px dari panjang sesi (menit) pada skala tetap. */
export function sessionHeightPx(minutes: number): number {
    return (minutes * CALENDAR_HOUR_PX) / MINUTES_PER_HOUR;
}

// Kotak teks label jam sumbu dan gelembung jam sekarang (`hour-axis.tsx`, domains/08-assistant-calendar/ui.md §2.5; R5 temuan 2, D-379 merujuk D-369/A1 #15).
// Label jam biasa duduk `pt-1` di bawah garis jamnya; label penutup `pb-1` di atas garis akhir; keduanya `text-xs` (baris 16px).
/** Jarak teks label jam dari garis jamnya (`pt-1`/`pb-1`). */
export const HOUR_LABEL_OFFSET_PX = spacingPx(1);
/** Tinggi baris teks label jam (`text-xs`). */
export const HOUR_LABEL_HEIGHT_PX = spacingPx(4);
/** Setengah tinggi gelembung jam sekarang (`text-xs` tanpa padding vertikal, dipusatkan pada menit sekarang). */
export const NOW_BUBBLE_HALF_PX = spacingPx(2);
/** Ruang kosong minimum antara gelembung jam sekarang dan teks label jam. */
export const NOW_LABEL_GAP_PX = 2;

/** Tepi atas kotak teks label jam (px dari awal sumbu); `hour === axis.end_hour` = label penutup di atas garis akhir. */
export function hourLabelTopPx(hour: number, axis: CalendarAxis): number {
    const linePx = (hour - axis.start_hour) * CALENDAR_HOUR_PX;

    return hour === axis.end_hour
        ? linePx - HOUR_LABEL_OFFSET_PX - HOUR_LABEL_HEIGHT_PX
        : linePx + HOUR_LABEL_OFFSET_PX;
}

/** Gelembung jam sekarang (pusat `nowPx` dari awal sumbu) bertumpuk dengan kotak teks label, termasuk ruang kosong minimum. */
export function nowCoversHourLabel(labelTopPx: number, nowPx: number): boolean {
    const reach = NOW_BUBBLE_HALF_PX + NOW_LABEL_GAP_PX;

    return (
        nowPx + reach > labelTopPx &&
        nowPx - reach < labelTopPx + HOUR_LABEL_HEIGHT_PX
    );
}

// Ukuran unsur sesi dalam px (D-360, D-371; design/02-design-tokens-ukuran.md §7.4, domains/08-assistant-calendar/ui-calendar-grid.md §3.1): kepala `h-4`, padding atas+bawah `py-1`, semua
// jarak `gap-1`, kotak `h-8` (ponsel `min-h-11`), tombol teks "+N lainnya" `h-4` (ponsel `h-11`), slot "Daftarkan" minimal
// `h-6` (ponsel `min-h-11`).
const HEAD_PX = spacingPx(4);
const PADDING_PX = spacingPx(2);
const GAP_PX = spacingPx(1);
const BOX_PX = { desktop: spacingPx(8), phone: spacingPx(11) } as const;
/** Ponsel: tombol teks di bawah dan slot setinggi target sentuh 44px (`h-11`/`min-h-11`), tidak diperluas menimpa kotak. */
const MORE_PX = { desktop: spacingPx(4), phone: spacingPx(11) } as const;
const SLOT_PX = { desktop: spacingPx(6), phone: spacingPx(11) } as const;
/** Ringkasan kolom sempit (D-372): padding 2 + label 16 + jarak 4 + tombol teks 16 + padding 2 = 40 (sesi 30 menit). */
const SUMMARY_PX = spacingPx(10);

// Lebar (D-375, D-377, design/02-design-tokens-ukuran.md §7.4, domains/08-assistant-calendar/ui-calendar-grid.md §3.1): nama kotak tidak pernah di bawah NAME_MIN_PX di lebar mana pun.
// Perkiraan deterministik dari lebar lajur terukur dan lebar huruf Plus Jakarta Sans 12px/500, tanpa
// mengukur teks saat jalan.
/** Lebar minimum nama pasien di kotak (semua lebar layar, D-375). */
export const NAME_MIN_PX = spacingPx(12);
/** Badge Baru terukur 44,4 px, dibulatkan ke atas, ditambah jarak gap-2. */
const NEW_BADGE_PX = 45 + spacingPx(2);
/** Padding kiri-kanan pita (`px-0.5`). */
const BAND_PADDING_PX = spacingPx(1);
/** Tombol teks sebaris: padding `px-1` 8, lebar minimal 24. */
const CHIP_PADDING_PX = spacingPx(2);
/** Lebar minimal tombol teks sebaris; ponsel 44px = `min-w-11` di `session-text-button.tsx`, target sentuh ≥ 44×44 (D-390). */
const CHIP_MIN_PX = { desktop: spacingPx(6), phone: spacingPx(11) } as const;
/**
 * Tepi kotak janji temu selain nama dan teks status (terukur 70,4 untuk nomor 1 angka): padding 16 + ikon 16 + tiga jarak
 * `gap-2` 24 + titik status 6 = 62, ditambah 9px per angka nomor (terukur 8,4).
 */
const CARD_CHROME_PX = 62;
const DIGIT_PX = 9;
/** Teks status: jarak `gap-1.5` 6 + lebar terukur per status (dibulatkan ke atas). */
const STATUS_GAP_PX = 6;
const STATUS_TEXT_PX: Record<CalendarAppointmentStatus, number> = {
    registered: 53,
    waiting: 62,
    in_service: 101,
    late: 58,
    completed: 42,
    no_show: 64,
};
/**
 * Kotak menunggu (terukur): border 4 + padding 16 + ikon jam pasir 16 + jarak 8 = 44; + jarak 8 + titik 6 = 58 (biasa) atau
 * + jarak 8 + ikon kalender 16 = 68 (pindah jadwal). Badge "Belum disetujui" 106 (terukur 105,2) menggantikan titik (+100)
 * atau ditambahkan dengan jarak 8 (+114). Teks "Pindah jadwal": jarak 4 + 79 (terukur 78,6).
 */
const PENDING_BASE_PX = 58;
const PENDING_RESCHEDULE_BASE_PX = 68;
const PENDING_BADGE_PX = 100;
const PENDING_RESCHEDULE_BADGE_PX = 114;
export const RESCHEDULE_TEXT_PX = 83;

/**
 * Ikon penanda pita `size-3` (design/02-design-tokens-ukuran.md §7.4): `ClockAlert` jadwal mundur (D-717) dan `TimerOff` melewati jam praktik (D-783);
 * jaraknya ke teks dan ke penanda lain `gap-1` = GAP_PX.
 */
const DELAY_ICON_PX = spacingPx(3);

// Bila font berganti, ukur ulang setiap huruf dengan text-xs font-medium tabular-nums pada huruf dasar 16 px.
// Ulangi 50 kali lalu bagi 50 (spasi: apit dua huruf, kurangi pengapit). Deretan `f` terkena kerning antar-f.
// Ukur di Mac dan Linux (CI), ambil terbesar, bulatkan ke atas ke 0,01 px. Dijaga B1 di AssistantCalendarWidthTest.php.
const GLYPH_PX: Record<string, number> = glyphWidths;
const WIDEST_GLYPH_PX = Math.max(...Object.values(GLYPH_PX));

/** Bulatkan sekali setelah menjumlahkan seluruh lebar huruf. */
export function estimateTextPx(text: string): number {
    let width = 0;
    for (const glyph of text) {
        width += GLYPH_PX[glyph] ?? WIDEST_GLYPH_PX;
    }
    return Math.ceil(width);
}

/** Kebutuhan lebar satu kotak selain nama (D-377): dasar (selalu tampak) dan teks status/badge (boleh disembunyikan). */
export type BoxNeeds = { basePx: number; statusPx: number };

export function appointmentNeeds(
    queueNumber: number,
    status: CalendarAppointmentStatus,
): BoxNeeds {
    return {
        basePx: CARD_CHROME_PX + DIGIT_PX * String(queueNumber).length,
        statusPx: STATUS_GAP_PX + STATUS_TEXT_PX[status],
    };
}

export function pendingNeeds(isReschedule: boolean): BoxNeeds {
    return isReschedule
        ? {
              basePx: PENDING_RESCHEDULE_BASE_PX,
              statusPx: PENDING_RESCHEDULE_BADGE_PX,
          }
        : { basePx: PENDING_BASE_PX, statusPx: PENDING_BADGE_PX };
}

/** Kebutuhan lebar kotak dari datanya (urutan `sessionBoxes`). */
export function boxNeeds(box: CalendarSessionBox): BoxNeeds {
    return box.is_pending
        ? pendingNeeds(box.is_reschedule_request)
        : appointmentNeeds(box.queue_number, box.status);
}

/**
 * Teks status/badge kotak tampak bila nama tetap ≥ NAME_MIN_PX dengan status tampil (D-377, keputusan per lebar kotak).
 * Lebar belum diketahui (`null`) = tampak.
 */
export function statusFits(
    cardPx: number | null,
    needs: BoxNeeds,
    extraPx = 0,
): boolean {
    return (
        cardPx === null ||
        cardPx - needs.basePx - needs.statusPx - extraPx >= NAME_MIN_PX
    );
}

/**
 * Sorot mengikuti keputusan status tanpa mengubah susunan sesi
 * (domains/08-assistant-calendar/ui-calendar-grid.md §3.4).
 */
export function newBadgeFits(
    cardPx: number | null,
    needs: BoxNeeds,
    showStatus: boolean,
): boolean {
    const visible = showStatus ? needs : { ...needs, statusPx: 0 };
    return statusFits(cardPx, visible, NEW_BADGE_PX);
}

/**
 * Teks status seragam per sesi (D-378 (b), pengecualian DESIGN aturan emas 5 khusus kalender): teks status kotak janji temu
 * dan badge kotak menunggu tampak hanya bila SETIAP kotak tampil di sesi itu bisa menampilkannya (kotak biasa: varian penuh
 * dan nama ≥ 48 dengan status; kotak menunggu: bukan varian tiny dan nama ≥ 48 dengan badge). Bila satu tidak bisa, semua
 * kotak sesi itu hanya ikon + titik (status tetap di `title`/`aria-label`/sr-only dan panel). `cardPx` kosong = lebar belum
 * diketahui.
 */
export function sessionShowsStatus(
    boxes: CalendarSessionBox[],
    cardPx: number[],
    variant: CardVariant,
): boolean {
    return boxes.every((box, index) => {
        const width = cardPx[index] ?? null;

        if (box.is_pending) {
            return variant !== 'tiny' && statusFits(width, boxNeeds(box));
        }

        return variant === 'full' && statusFits(width, boxNeeds(box));
    });
}

/**
 * Masukan lebar aturan muat (D-375, D-377): lebar lajur terukur (kolom ÷ lajur saat diam), teks label kiri, "+N" sudah ringkas
 * sejak awal (Week/lajur/ponsel), teks status kotak dipakai (varian penuh), kebutuhan lebar tiap kotak (urutan tampil), dan
 * banyak pending (teks ringkasan). `null` = lebar belum diketahui (render pertama/test tanpa tata letak): hanya aturan tinggi.
 */
export type SessionWidth = {
    lanePx: number;
    sideLabel: string;
    compact: boolean;
    showStatus: boolean;
    boxes: BoxNeeds[];
    pending: number;
};

/**
 * Bentuk penanda jadwal mundur di pita (D-717). `startOnly`: label memakai jam mulai + kuota ("09.00 · 5/5") sebagai pengganti rentang jam;
 * `text`: teks penanda ("Mundur 40 menit", "40 menit", atau ikon saja).
 */
export type DelayMark = { startOnly: boolean; text: DelayMarkText };

/** Masukan penanda: menit jadwal mundur dan teks label kepala "09.00–12.00 · 5/5"; jam mulai + kuota sudah di `SessionWidth.sideLabel`. */
export type SessionDelay = { minutes: number; headLabel: string };

/**
 * Bentuk penanda "Melewati jam praktik" di pita (D-783). `startOnly` sama artinya dengan `DelayMark`; bila kedua penanda ada, nilainya sama.
 * `text`: kalimat penuh, "N belum dilayani", "N", atau ikon saja.
 */
export type PastHoursMark = { startOnly: boolean; text: PastHoursMarkText };

/** Masukan penanda melewati jam praktik: jumlah pasien belum dilayani dan teks label kepala (sama dengan `SessionDelay.headLabel`). */
export type SessionPastHours = { count: number; headLabel: string };

/** Penanda yang tampil di satu sesi; `null` = penanda itu tidak tampil. */
type Marks = { delay: DelayMark | null; pastHours: PastHoursMark | null };

/** Masukan kedua penanda sesi. */
type MarkInput = {
    delay: SessionDelay | null;
    pastHours: SessionPastHours | null;
};

/** Urutan lipat di kepala, hanya jadwal mundur (D-717): berhenti di bentuk pertama yang muat; ikon saja hanya bila ketiganya tidak muat. */
const HEAD_MARKS: DelayMark[] = [
    { startOnly: false, text: 'full' },
    { startOnly: false, text: 'minutes' },
    { startOnly: true, text: 'minutes' },
];
const ICON_MARK: DelayMark = { startOnly: true, text: 'icon' };
const PAST_ICON_MARK: PastHoursMark = { startOnly: true, text: 'icon' };

/** Urutan lipat di kepala, hanya melewati jam praktik (D-783); ikon saja bila keempatnya tidak muat. */
const PAST_HEAD_MARKS: PastHoursMark[] = [
    { startOnly: false, text: 'full' },
    { startOnly: false, text: 'short' },
    { startOnly: true, text: 'short' },
    { startOnly: true, text: 'count' },
];

/** Urutan lipat di kepala, keduanya (D-783): dua ikon; bila tidak muat, hanya ikon melewati jam praktik (lebih mendesak dari jadwal mundur). */
const BOTH_HEAD_MARKS: Marks[] = [
    {
        delay: { startOnly: false, text: 'minutes' },
        pastHours: { startOnly: false, text: 'short' },
    },
    {
        delay: { startOnly: true, text: 'minutes' },
        pastHours: { startOnly: true, text: 'count' },
    },
    { delay: ICON_MARK, pastHours: PAST_ICON_MARK },
];
const BOTH_LAST_MARKS: Marks = { delay: null, pastHours: PAST_ICON_MARK };

/**
 * Baris kedua label kiri berkotak (D-717, D-783): bentuk yang dicoba berurutan sebelum kotak dilipat. Tanpa kata "Mundur" dan tanpa kalimat penuh.
 */
const SIDE_DELAY_MARKS: Marks[] = [
    { delay: { startOnly: false, text: 'minutes' }, pastHours: null },
    { delay: { startOnly: false, text: 'icon' }, pastHours: null },
];
const SIDE_PAST_MARKS: Marks[] = [
    { delay: null, pastHours: { startOnly: false, text: 'count' } },
    { delay: null, pastHours: { startOnly: false, text: 'icon' } },
];
const SIDE_BOTH_MARKS: Marks[] = [
    {
        delay: { startOnly: false, text: 'minutes' },
        pastHours: { startOnly: false, text: 'count' },
    },
    {
        delay: { startOnly: false, text: 'icon' },
        pastHours: { startOnly: false, text: 'count' },
    },
    {
        delay: { startOnly: false, text: 'icon' },
        pastHours: { startOnly: false, text: 'icon' },
    },
    { delay: null, pastHours: { startOnly: false, text: 'icon' } },
];
const NO_MARKS: Marks = { delay: null, pastHours: null };

export type SessionChip =
    | { kind: 'more'; hidden: number }
    | { kind: 'all'; total: number }
    | { kind: 'register' };

/**
 * Letak tombol teks sesi (D-371): `below` = baris sendiri di bawah kotak terakhir, `head` = kanan baris kepala, `inline` =
 * sebaris di kanan kotak (sesi tanpa kepala), `alone` = satu-satunya unsur (pita tidak muat satu kotak).
 */
export type ChipPlace = 'below' | 'head' | 'inline' | 'alone';

/** Hasil aturan muat satu sesi (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-371). */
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
    /** Langkah (a) D-377: "+N lainnya" sebaris diringkas menjadi "+N" agar nama muat. */
    compactChip: boolean;
    /** Lebar perkiraan tiap kotak tampil (px, D-377); kosong bila lebar belum diketahui. Dasar keputusan teks status. */
    cardPx: number[];
    /** Ringkasan menambahkan " · Belum disetujui" (D-377: hanya bila muat; jumlah tidak pernah digantikan). */
    summaryPending: boolean;
    /** Bentuk penanda jadwal mundur (D-717); `null` bila sesi tanpa jadwal mundur. Tidak mengubah tinggi pita atau banyak kotak kecuali lipatan lebar label kiri. */
    delayMark: DelayMark | null;
    /** Bentuk penanda melewati jam praktik (D-783); `null` bila tidak ada. Aturan pengaruhnya sama dengan `delayMark`. */
    pastHoursMark: PastHoursMark | null;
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
    compactChip: false,
    cardPx: [],
    summaryPending: false,
    delayMark: null,
    pastHoursMark: null,
};

/** Tinggi tumpukan unsur dengan jarak `gap-1` di antaranya. */
function stacked(units: number[]): number {
    return (
        units.reduce((sum, unit) => sum + unit, 0) +
        GAP_PX * Math.max(units.length - 1, 0)
    );
}

/**
 * Aturan muat deterministik sesi tanpa wadah (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-360, D-371, D-372): kepala di atas bila kepala + 1 kotak
 * muat, bila tidak label kiri "16.00 · 5/5" (setiap sesi menyebut jam + kuota, D-372); kotak sebanyak yang muat; kotak
 * tersembunyi menjadi "+N lainnya" di bawah kotak terakhir bila barisnya muat, bila tidak di kanan kepala, bila tanpa kepala
 * (atau di ponsel) sebaris di kanan kotak. Walk-in tanpa kotak tersembunyi: slot "Daftarkan" di sisa ruang bila ≥ jarak +
 * slot (24px, ponsel 44px), bila tidak tombol teks "Daftarkan" di label (desktop; menimpa label saat hover/fokus tanpa
 * memakan lebar, D-372) atau sebaris (ponsel). Pita yang tidak muat satu kotak = label kiri + satu tombol teks. Kolom sempit
 * (`narrow`: Week, lajur beririsan) yang kepala + 1 kotaknya tidak muat = label + "N pasien" tanpa kotak (`summaryOnly`).
 * Pita yang menerima walk-in selalu punya tepat satu jalur fokus menuju walk-in (slot atau tombol teks). Sesi dengan jadwal mundur (`delay`)
 * atau yang melewati jam praktik (`pastHours`) memakai baris label yang ada: kepala memilih bentuk penanda menurut lebar, label kiri menambah
 * baris kedua yang ikut dihitung dalam lebar sel label sehingga nama kotak tetap ≥ NAME_MIN_PX (D-717, D-783); tinggi pita dan banyak kotak
 * tidak berubah oleh penanda di kepala.
 */
export function fitSessionBoxes(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
    narrow = false,
    width: SessionWidth | null = null,
    delay: SessionDelay | null = null,
    pastHours: SessionPastHours | null = null,
): SessionFit {
    const input: MarkInput = { delay, pastHours };
    const fit = foldToWidth(height, count, walkIn, phone, narrow, width, input);

    if (!fit.summaryOnly || width === null || width.pending === 0) {
        return withMarks(fit, width, input, phone);
    }

    // D-377: ringkasan selalu "N pasien"; " · Belum disetujui" hanya bila muat di lebar lajur (tombol tanpa padding kiri).
    const text = `${count} pasien · ${CALENDAR_TEXT.pendingBadge}`;

    return withMarks(
        {
            ...fit,
            summaryPending:
                estimateTextPx(text) <= width.lanePx - BAND_PADDING_PX,
        },
        width,
        input,
        phone,
    );
}

/** Lebar satu penanda: ikon + (jarak + teks) bila ada teks tampak. */
function iconTextPx(shown: string | null): number {
    return (
        DELAY_ICON_PX + (shown === null ? 0 : GAP_PX + estimateTextPx(shown))
    );
}

/** Lebar tiap penanda yang tampil, urut tampil (jadwal mundur lalu melewati jam praktik). */
function markWidths(input: MarkInput, marks: Marks): number[] {
    const widths: number[] = [];

    if (input.delay !== null && marks.delay !== null) {
        widths.push(
            iconTextPx(delayMarkText(input.delay.minutes, marks.delay.text)),
        );
    }

    if (input.pastHours !== null && marks.pastHours !== null) {
        widths.push(
            iconTextPx(
                pastHoursMarkText(input.pastHours.count, marks.pastHours.text),
            ),
        );
    }

    return widths;
}

/** Penanda pertama yang tampil menentukan label kepala: jam mulai + kuota bila `startOnly`. */
function marksStartOnly(marks: Marks): boolean {
    return (marks.delay ?? marks.pastHours)?.startOnly === true;
}

/** Bentuk lipat kepala yang dicoba berurutan, dan bentuk terakhir bila tidak satu pun muat. */
function headForms(input: MarkInput): { forms: Marks[]; last: Marks } {
    if (input.pastHours === null) {
        return {
            forms: HEAD_MARKS.map((delay) => ({ delay, pastHours: null })),
            last: { delay: ICON_MARK, pastHours: null },
        };
    }

    if (input.delay === null) {
        return {
            forms: PAST_HEAD_MARKS.map((pastHours) => ({
                delay: null,
                pastHours,
            })),
            last: { delay: null, pastHours: PAST_ICON_MARK },
        };
    }

    return { forms: BOTH_HEAD_MARKS, last: BOTH_LAST_MARKS };
}

/**
 * Bentuk penanda di kepala: bentuk pertama (dari yang terpanjang) yang muat di lebar kepala setelah tombol teks di kanan; lebar = label + tiap
 * penanda (jarak + ikon + jarak + teks). Tidak ada yang muat = bentuk terakhir (D-717, D-783).
 */
function headMarks(
    fit: SessionFit,
    width: SessionWidth | null,
    input: MarkInput,
    headLabel: string,
    phone: boolean,
): Marks {
    const { forms, last } = headForms(input);

    if (width === null) {
        return forms[0];
    }

    const available =
        width.lanePx -
        BAND_PADDING_PX -
        chipPx(fit, width.compact || fit.compactChip, phone, 'head');

    return (
        forms.find(
            (marks) =>
                markWidths(input, marks).reduce(
                    (sum, markPx) => sum + GAP_PX + markPx,
                    estimateTextPx(
                        marksStartOnly(marks) ? width.sideLabel : headLabel,
                    ),
                ) <= available,
        ) ?? last
    );
}

/** Bentuk baris kedua label kiri berkotak yang dicoba berurutan (D-717, D-783); `[NO_MARKS]` bila sesi tanpa penanda. */
function sideForms(input: MarkInput): Marks[] {
    if (input.delay !== null && input.pastHours !== null) {
        return SIDE_BOTH_MARKS;
    }

    if (input.delay !== null) {
        return SIDE_DELAY_MARKS;
    }

    return input.pastHours === null ? [NO_MARKS] : SIDE_PAST_MARKS;
}

/** Menempelkan bentuk penanda pada hasil aturan muat (D-717, D-783): kepala menurut lebar, label kiri sudah dipilih saat lipatan lebar. */
function withMarks(
    fit: SessionFit,
    width: SessionWidth | null,
    input: MarkInput,
    phone: boolean,
): SessionFit {
    const headLabel = (input.delay ?? input.pastHours)?.headLabel;

    if (headLabel === undefined) {
        return fit;
    }

    const apply = (marks: Marks): SessionFit => ({
        ...fit,
        delayMark: marks.delay,
        pastHoursMark: marks.pastHours,
    });

    if (fit.showLabel) {
        return apply(headMarks(fit, width, input, headLabel, phone));
    }

    // Pita terlalu pendek untuk kotak: label kiri satu baris (min-h-8) + tombol teks; penanda ikon saja di baris itu, tanpa cek lebar.
    if (fit.sideLabel && fit.visibleCount === 0) {
        return apply({
            delay: input.delay === null ? null : ICON_MARK,
            pastHours: input.pastHours === null ? null : PAST_ICON_MARK,
        });
    }

    // Lebar belum diketahui: label kiri dengan bentuk pertama baris kedua.
    if (fit.sideLabel && width === null) {
        return apply(sideForms(input)[0]);
    }

    return fit;
}

/**
 * Lipatan lebar deterministik (D-375, D-377). Untuk setiap banyak kotak (dari terbanyak yang muat tinggi): (a) "+N lainnya"
 * → "+N", (b) label kiri sudah jam mulai + kuota, (c) teks status kotak yang tidak muat → sr-only; bila nama tetap < 48 →
 * (d) kotak terakhir dilipat ke "+N"; kotak tinggal 0 → (e) bentuk ringkasan D-372.
 */
function foldToWidth(
    height: number,
    count: number,
    walkIn: boolean,
    phone: boolean,
    narrow: boolean,
    width: SessionWidth | null,
    input: MarkInput,
): SessionFit {
    let cap = count;

    for (;;) {
        const fit = fitByHeight(height, count, walkIn, phone, narrow, cap);

        if (fit.visibleCount === 0) {
            return fit;
        }

        const accepted = acceptWidth(fit, width, phone, input);

        if (accepted !== null) {
            return accepted;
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

/**
 * Lebar tombol teks di letak tertentu + jarak (perkiraan); "Daftarkan" desktop bertumpuk di label sehingga tidak dihitung. Di kepala
 * hanya "+N lainnya" yang memakan lebar baris label.
 */
function chipPx(
    fit: SessionFit,
    compact: boolean,
    phone: boolean,
    place: ChipPlace,
): number {
    if (fit.chip === null || fit.chipPlace !== place) {
        return 0;
    }

    if (place === 'head' && fit.chip.kind !== 'more') {
        return 0;
    }

    let text: string = CALENDAR_TEXT.registerShort;

    if (fit.chip.kind === 'more') {
        text = compact ? `+${fit.chip.hidden}` : `+${fit.chip.hidden} lainnya`;
    }

    return (
        Math.max(
            estimateTextPx(text) + CHIP_PADDING_PX,
            CHIP_MIN_PX[phone ? 'phone' : 'desktop'],
        ) + GAP_PX
    );
}

/** Lebar sel label kiri: yang terlebar dari baris label dan baris penanda (penanda dipisah `gap-x-1`, D-717, D-783). */
function sideCellPx(
    width: SessionWidth,
    input: MarkInput,
    marks: Marks,
): number {
    const widths = markWidths(input, marks);
    const row =
        widths.reduce((sum, markPx) => sum + markPx, 0) +
        GAP_PX * Math.max(widths.length - 1, 0);

    return Math.max(estimateTextPx(width.sideLabel), row);
}

/** Lebar perkiraan tiap kotak tampil: label kiri sebaris kotak pertama, tombol teks sebaris kotak terakhir. */
function cardWidths(
    fit: SessionFit,
    cellPx: number,
    width: SessionWidth,
    compact: boolean,
    phone: boolean,
): number[] {
    const row = width.lanePx - BAND_PADDING_PX;
    const side = fit.sideLabel ? cellPx + GAP_PX : 0;
    const chip = chipPx(fit, compact, phone, 'inline');

    return Array.from({ length: fit.visibleCount }, (_, index) => {
        const first = index === 0 ? side : 0;
        const last = index === fit.visibleCount - 1 ? chip : 0;

        return row - first - last;
    });
}

/** Setiap kotak menyisakan ≥ NAME_MIN_PX untuk nama, dengan atau tanpa teks status. */
function namesFit(
    cards: number[],
    boxes: BoxNeeds[],
    withStatus: boolean,
): boolean {
    return cards.every((cardPx, index) => {
        const needs = boxes[index];
        const status = withStatus ? needs.statusPx : 0;

        return cardPx - needs.basePx - status >= NAME_MIN_PX;
    });
}

/**
 * Langkah (a)–(c) D-377 untuk banyak kotak tertentu; `null` = tidak cukup, lipat satu kotak. Sesi berpenanda di label kiri mencoba bentuk baris
 * penanda dari yang terlebar pada setiap langkah (D-717: "N menit" lalu ikon; D-783: "N" lalu ikon; keduanya: "N menit" + "N", ikon + "N",
 * dua ikon, ikon melewati jam praktik saja): penanda diperkecil sebelum kotak dilipat.
 */
function acceptWidth(
    fit: SessionFit,
    width: SessionWidth | null,
    phone: boolean,
    input: MarkInput,
): SessionFit | null {
    if (width === null) {
        return fit;
    }

    const boxes = width.boxes.slice(0, fit.visibleCount);
    const inlineMore = fit.chip?.kind === 'more' && fit.chipPlace === 'inline';
    const tries =
        width.compact || !inlineMore ? [width.compact] : [false, true];
    const forms = fit.sideLabel ? sideForms(input) : [NO_MARKS];

    for (const marks of forms) {
        const cellPx = sideCellPx(width, input, marks);
        const delayMark = marks.delay;
        const pastHoursMark = marks.pastHours;

        // (a): status tampak, "+N lainnya" dulu lalu "+N".
        for (const compact of tries) {
            const cards = cardWidths(fit, cellPx, width, compact, phone);

            if (namesFit(cards, boxes, width.showStatus)) {
                return {
                    ...fit,
                    compactChip: compact,
                    cardPx: cards,
                    delayMark,
                    pastHoursMark,
                };
            }
        }

        // (c): "+N" ringkas, teks status kotak yang tidak muat → sr-only (diputuskan per kotak oleh `statusFits`).
        const compact = width.compact || inlineMore;
        const cards = cardWidths(fit, cellPx, width, compact, phone);

        if (namesFit(cards, boxes, false)) {
            return {
                ...fit,
                compactChip: compact,
                cardPx: cards,
                delayMark,
                pastHoursMark,
            };
        }
    }

    return null;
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
    // D-378 (a): ponsel tidak menaruh tombol "Daftarkan" di sesi berpasien (kotak nama didahulukan); walk-in lewat menu
    // "Daftar walk-in". Slot 44px tetap tampil bila muat di sisa ruang.
    const registerChip = walkIn && !slot && !phone;

    return {
        ...EMPTY_FIT,
        showLabel,
        sideLabel: !showLabel,
        visibleCount: visible,
        showRegister: slot,
        chip: registerChip ? { kind: 'register' } : null,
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

    // D-378 (a): sesi berpasien tanpa tombol "Daftarkan" di ponsel; hanya "+N" bila ada kotak tersembunyi.
    const chip: SessionChip | null =
        count > 1 ? { kind: 'more', hidden: count - 1 } : null;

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
 * boleh lewat `style` di kalender (05-code-style-react.md §4.4, D-310 butir 10): variabel hasil hitung, dipakai lewat kelas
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

/**
 * Sumbu tampilan Hari dihitung di klien dari kolom yang TAMPIL (D-378 (c)): jam penuh floor(awal sesi pertama) ..
 * ceil(akhir sesi terakhir), aturan yang sama dengan server (domains/08-assistant-calendar/ui.md §2.5, domains/08-assistant-calendar/spec.md §4.3) tanpa jam tambahan, termasuk sesi kosong yang
 * disembunyikan saat diam (pita samar saat drag tetap di dalam sumbu, D-328/D-329). Memperbaiki ponsel satu dokter (kolom
 * difilter di klien, sumbu server dari semua dokter). Tanpa sesi = sumbu server (pola "Tidak ada sesi"/Cuti tetap tampil).
 */
export function dayAxis(
    columns: Pick<CalendarColumn, 'sessions'>[],
    serverAxis: CalendarAxis,
): CalendarAxis {
    const sessions = columns.flatMap((column) => column.sessions);

    if (sessions.length === 0) {
        return serverAxis;
    }

    const start = Math.max(
        0,
        Math.floor(
            Math.min(...sessions.map((session) => session.start_minute)) /
                MINUTES_PER_HOUR,
        ),
    );
    const end = Math.min(
        24,
        Math.ceil(
            Math.max(...sessions.map((session) => session.end_minute)) /
                MINUTES_PER_HOUR,
        ),
    );

    return { start_hour: start, end_hour: Math.max(end, start + 1) };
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

/** Satu celah gambar di kolom: ruang di dalam sumbu yang tidak tertutup blok sesi (domains/08-assistant-calendar/ui.md §2.7). */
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
 * `exceptions`) dan Tidak tersedia. Kolom tanpa sesi dan tanpa Cuti = satu celah "Tidak ada sesi" (domains/08-assistant-calendar/ui.md §2.7).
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
