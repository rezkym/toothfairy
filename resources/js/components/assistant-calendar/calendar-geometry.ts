import type { CSSProperties } from 'react';
import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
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
export const CALENDAR_HOUR_PX = 80;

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
export const HOUR_LABEL_OFFSET_PX = 4;
/** Tinggi baris teks label jam (`text-xs`). */
export const HOUR_LABEL_HEIGHT_PX = 16;
/** Setengah tinggi gelembung jam sekarang (`text-xs` tanpa padding vertikal, dipusatkan pada menit sekarang). */
export const NOW_BUBBLE_HALF_PX = 8;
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
const HEAD_PX = 16;
const PADDING_PX = 8;
const GAP_PX = 4;
const BOX_PX = { desktop: 32, phone: 44 } as const;
/** Ponsel: tombol teks di bawah dan slot setinggi target sentuh 44px (`h-11`/`min-h-11`), tidak diperluas menimpa kotak. */
const MORE_PX = { desktop: 16, phone: 44 } as const;
const SLOT_PX = { desktop: 24, phone: 44 } as const;
/** Ringkasan kolom sempit (D-372): padding 2 + label 16 + jarak 4 + tombol teks 16 + padding 2 = 40 (sesi 30 menit). */
const SUMMARY_PX = 40;

// Lebar (D-375, D-377, design/02-design-tokens-ukuran.md §7.4, domains/08-assistant-calendar/ui-calendar-grid.md §3.1): nama kotak tidak pernah di bawah NAME_MIN_PX di lebar mana pun.
// Perkiraan deterministik dari lebar lajur terukur dan angka TERUKUR di browser (K4r4, font Lexend 12px/500), tanpa
// mengukur teks saat jalan.
/** Lebar minimum nama pasien di kotak (semua lebar layar, D-375). */
export const NAME_MIN_PX = 48;
/** Huruf `text-xs` 500 (terukur 5,45–5,87px per huruf) dan margin kecil per teks (D-377). */
const TEXT_XS_CHAR_PX = 5.6;
const TEXT_MARGIN_PX = 4;
/** Padding kiri-kanan pita (`px-0.5`). */
const BAND_PADDING_PX = 4;
/** Tombol teks sebaris: padding `px-1` 8, lebar minimal 24. */
const CHIP_PADDING_PX = 8;
/** Lebar minimal tombol teks sebaris; ponsel 44px = `min-w-11` di `session-text-button.tsx`, target sentuh ≥ 44×44 (D-390). */
const CHIP_MIN_PX = { desktop: 24, phone: 44 } as const;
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

/** Perkiraan lebar teks `text-xs` (px, D-377): huruf × 5,6 + margin 4. */
export function estimateTextPx(text: string): number {
    return text.length * TEXT_XS_CHAR_PX + TEXT_MARGIN_PX;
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
    const fit = foldToWidth(height, count, walkIn, phone, narrow, width);

    if (!fit.summaryOnly || width === null || width.pending === 0) {
        return fit;
    }

    // D-377: ringkasan selalu "N pasien"; " · Belum disetujui" hanya bila muat di lebar lajur (tombol tanpa padding kiri).
    const text = `${count} pasien · ${CALENDAR_TEXT.pendingBadge}`;

    return {
        ...fit,
        summaryPending: estimateTextPx(text) <= width.lanePx - BAND_PADDING_PX,
    };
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
): SessionFit {
    let cap = count;

    for (;;) {
        const fit = fitByHeight(height, count, walkIn, phone, narrow, cap);

        if (fit.visibleCount === 0) {
            return fit;
        }

        const accepted = acceptWidth(fit, width, phone);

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

/** Lebar tombol teks sebaris + jarak (perkiraan); "Daftarkan" desktop bertumpuk di label sehingga tidak dihitung. */
function inlineChipPx(
    fit: SessionFit,
    compact: boolean,
    phone: boolean,
): number {
    if (fit.chip === null || fit.chipPlace !== 'inline') {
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

/** Lebar perkiraan tiap kotak tampil: label kiri sebaris kotak pertama, tombol teks sebaris kotak terakhir. */
function cardWidths(
    fit: SessionFit,
    width: SessionWidth,
    compact: boolean,
    phone: boolean,
): number[] {
    const row = width.lanePx - BAND_PADDING_PX;
    const side = fit.sideLabel ? estimateTextPx(width.sideLabel) + GAP_PX : 0;
    const chip = inlineChipPx(fit, compact, phone);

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

/** Langkah (a)–(c) D-377 untuk banyak kotak tertentu; `null` = tidak cukup, lipat satu kotak. */
function acceptWidth(
    fit: SessionFit,
    width: SessionWidth | null,
    phone: boolean,
): SessionFit | null {
    if (width === null) {
        return fit;
    }

    const boxes = width.boxes.slice(0, fit.visibleCount);
    const inlineMore = fit.chip?.kind === 'more' && fit.chipPlace === 'inline';
    const tries =
        width.compact || !inlineMore ? [width.compact] : [false, true];

    // (a): status tampak, "+N lainnya" dulu lalu "+N".
    for (const compact of tries) {
        const cards = cardWidths(fit, width, compact, phone);

        if (namesFit(cards, boxes, width.showStatus)) {
            return { ...fit, compactChip: compact, cardPx: cards };
        }
    }

    // (c): "+N" ringkas, teks status kotak yang tidak muat → sr-only (diputuskan per kotak oleh `statusFits`).
    const compact = width.compact || inlineMore;
    const cards = cardWidths(fit, width, compact, phone);

    return namesFit(cards, boxes, false)
        ? { ...fit, compactChip: compact, cardPx: cards }
        : null;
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
