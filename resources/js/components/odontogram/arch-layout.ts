import { odontogramLayout } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramMode,
    OdontogramQuadrant,
} from '@/components/odontogram/odontogram-options';
import type { ArchJaw } from '@/components/odontogram/odontogram-arch';
import {
    toothFrameMm,
    toothInfo,
    toothWidthMm,
} from '@/components/odontogram/tooth-anatomy';

/*
 * Konstanta ukuran grafik rahang. Satuan di akhir nama: `Mm` = mm anatomi (dikalikan `--odo-mm`), `Px` = piksel layar.
 * Nilai yang berpasangan dengan token CSS di odontogram.css dikunci oleh arch-layout.test.tsx; TS adalah sumbernya.
 */

/** Jarak antarbaris rahang (mm). */
export const ROW_GAP_MM = 1.4;

/** Baris nomor gigi di luar gambar: teks `text-xs leading-4` (px). */
export const NUMBER_ROW_PX = 16;

/** Slot chip singkatan di luar gambar gigi, sisi akar (px); token CSS `--odo-chip-slot`. */
export const CHIP_SLOT_PX = 18;

/** Jarak slot chip ke gambar gigi (px). */
export const CHIP_SLOT_MARGIN_PX = 2;

/** Tinggi tetap per baris rahang di luar gambar: nomor gigi dan slot chip (px). */
export const ROW_FIXED_PX = NUMBER_ROW_PX + CHIP_SLOT_PX + CHIP_SLOT_MARGIN_PX;

/** Tinggi tiga baris titik (plak, perdarahan, pus) per baris rahang: tiap baris 12px (titik 6px) + jarak ke nomor (px). */
export const FLAG_ROWS_PX = 40;

/** Bantalan atas-bawah grafik 16px dan selisih pembulatan baris ±8px (px). */
export const ARCH_VERTICAL_SLACK_PX = 24;

/** Batas ukuran gigi (px per mm) agar grafik tetap terbaca dan muat di dalam kartu. */
export const MIN_MM = 3.2;
export const MAX_MM = 8;

/** Porsi lebar baris terlebar yang diisi gigi; sisanya dibagi rata menjadi jarak antargigi. */
export const FILL = 0.86;

/** Panel probing berbagi ruang: grafik memakai hampir seluruh sisa lebar agar gigi tetap terbaca. */
export const FILL_FOCUS = 0.96;

/** Ponsel: ukuran tetap, bingkai bergulir horizontal (ODONTO-08). */
export const MOBILE_MM = 5;
export const MOBILE_GAP_MM = 2.4;

/** Lebar layar di bawah ini = ponsel (design/02-design-tokens.md §11; sama dengan `hooks/use-is-phone.ts`), px. */
export const PHONE_BREAKPOINT_PX = 768;

/** Bantalan kiri-kanan bingkai grafik di desktop: dua sisi `--odo-inner-pad` 16px (px). */
export const INNER_PAD_PX = 32;

/** Ruang kiri untuk keterangan baris titik (Plak/Perdarahan/Pus) dan label baris Campuran (px); token `--odo-flag-legend`. */
export const FLAG_LEGEND_PX = 96;

/** Jarak bawah grafik ke tepi layar (px). */
export const VIEWPORT_BOTTOM_GAP_PX = 12;

/** Grafik yang jauh di bawah layar tetap setinggi minimal 40% tinggi layar. */
export const MIN_VIEWPORT_SHARE = 0.4;

/** Jarak antarbaris Campuran minimal (px) agar baris permanen dan susu tidak berdesakan. */
export const MIXED_ROW_GAP_MIN_PX = 16;

/** Bantalan kolom gigi di kiri-kanan mahkota (mm). */
export const COLUMN_PAD_MM = 0.8;

/** Bantalan tiap sisi garis tengah (mm); token `--odo-midline-pad`. */
export const ARCH_MIDLINE_PAD_MM = 0.6;

/** Jarak tampak bukal ↔ oklusal dalam satu kolom gigi (mm); token `--odo-stack-gap`. */
export const ARCH_STACK_GAP_MM = 0.6;

/** Sisa pembulatan lebar baris yang tidak dibagi menjadi jarak antargigi (mm). */
const ROW_SPARE_MM = 0.4;

type ArchRowShape = { quadrants: { teeth: number[] }[] };

export type ArchSpace = { width: number; height: number; mobile: boolean };

/** Lebar kolom gigi grafik (mahkota + bantalan), mm. */
export const archColumnMm = (tooth: number) =>
    toothWidthMm(tooth) + COLUMN_PAD_MM;

export const rowQuadrants = (row: ArchRowShape) =>
    row.quadrants.map((quadrant) => quadrant.teeth);

export const isPrimaryRow = (row: ArchRowShape) =>
    toothInfo(row.quadrants[0].teeth[0]).primary;

/** Lebar satu baris rahang (mm) tanpa jarak tambahan: kolom semua gigi + bantalan garis tengah. */
export function archRowWidthMm(quadrants: number[][]): number {
    return (
        quadrants.flat().reduce((sum, tooth) => sum + archColumnMm(tooth), 0) +
        ARCH_MIDLINE_PAD_MM * 2
    );
}

/** Posisi kolom gigi dalam satu baris (satuan 0,1 mm): kolom = gigi + bantalan + jarak antargigi `gapMm`. */
export function archColumns(quadrants: number[][], gapMm: number) {
    const columns: { tooth: number; x: number; width: number }[] = [];
    let x = 0;

    quadrants.forEach((teeth, side) => {
        if (side > 0) {
            x += ARCH_MIDLINE_PAD_MM * 20;
        }

        for (const tooth of teeth) {
            const width = (archColumnMm(tooth) + gapMm) * 10;

            columns.push({ tooth, x, width });
            x += width;
        }
    });

    return { columns, total: x };
}

/** Baris yang tampil: tata letak mode, dibatasi rahang, rahang gigi aktif (probing), dan sisi pasien. */
export function archRows(
    mode: OdontogramMode,
    jaw: ArchJaw,
    focusJaw: 'upper' | 'lower' | null,
    focusSide: 'right' | 'left' | null,
): { jaw: 'upper' | 'lower'; quadrants: OdontogramQuadrant[] }[] {
    return odontogramLayout(mode)
        .filter((row) => jaw === 'both' || row.jaw === jaw)
        .filter((row) => focusJaw === null || row.jaw === focusJaw)
        .map((row) => ({
            jaw: row.jaw,
            quadrants:
                focusSide === null
                    ? row.quadrants
                    : row.quadrants.filter(
                          (quadrant) =>
                              toothInfo(quadrant.teeth[0]).side === focusSide,
                      ),
        }));
}

/**
 * Probing di Campuran dua rahang = hanya rahang gigi aktif (baris permanen + susu), agar muat setinggi panel tanpa
 * memperkecil gigi di bawah ukuran Permanen.
 */
export function archFocusJaw(
    mode: OdontogramMode,
    jaw: ArchJaw,
    focusTooth: number | null,
): 'upper' | 'lower' | null {
    return focusTooth !== null && mode === 'mixed' && jaw === 'both'
        ? toothInfo(focusTooth).jaw
        : null;
}

/** Ukuran baris yang tampil: lebar baris terlebar (mm), tinggi semua baris (mm), bagian tinggi tetap (px). */
function archUnits(rows: ArchRowShape[], flagRows: boolean) {
    const widthMm = Math.max(
        ...rows.map((row) => archRowWidthMm(rowQuadrants(row))),
    );
    const heightMm =
        rows.reduce((sum, row) => {
            const frame = toothFrameMm(isPrimaryRow(row));

            return sum + frame.profile + ARCH_STACK_GAP_MM + frame.occlusal;
        }, 0) +
        ROW_GAP_MM * (rows.length - 1);
    const rowPx = ROW_FIXED_PX + (flagRows ? FLAG_ROWS_PX : 0);

    return {
        widthMm,
        heightMm,
        fixedPx: rows.length * rowPx + ARCH_VERTICAL_SLACK_PX,
        rowGapMm: ROW_GAP_MM,
    };
}

/**
 * Baris pengukur tinggi: Campuran memakai ukuran gigi yang sama dengan Permanen (dihitung dari baris permanen saja);
 * baris susu menambah tinggi dan halaman boleh digulir vertikal. Saat probing ukuran mengikuti tinggi kolom panel untuk
 * semua baris yang tampil.
 */
function archSizingRows(
    rows: ArchRowShape[],
    mixed: boolean,
    focused: boolean,
): ArchRowShape[] {
    return mixed && !focused ? rows.filter((row) => !isPrimaryRow(row)) : rows;
}

/** Jarak antargigi per baris (mm): sisa lebar tiap baris dibagi rata ke semua giginya. */
function archGaps(rows: ArchRowShape[], inner: number, mm: number): number[] {
    return rows.map((row) => {
        const teeth = row.quadrants.reduce(
            (sum, quadrant) => sum + quadrant.teeth.length,
            0,
        );
        const spare =
            inner / mm - archRowWidthMm(rowQuadrants(row)) - ROW_SPARE_MM;

        return Math.max(0, Math.floor((spare / teeth) * 100) / 100);
    });
}

/**
 * Ukuran gigi (px per mm) dan jarak antargigi per baris (mm): ukuran terutama dari LEBAR (gigi mengisi ±86% baris
 * terlebar), dibatasi tinggi ruang dan batas min/maks; sisa lebar tiap baris dibagi rata menjadi jarak antargigi sehingga
 * semua baris (termasuk baris susu) membentang hampir selebar kartu.
 */
export function archScale(
    rows: ArchRowShape[],
    space: ArchSpace | null,
    flagRows: boolean,
    focused = false,
) {
    const units = archUnits(rows, flagRows);
    const mixed =
        rows.some(isPrimaryRow) && rows.some((row) => !isPrimaryRow(row));

    if (space === null || space.width <= 0 || space.mobile) {
        return {
            units,
            mm: space?.mobile ? MOBILE_MM : null,
            // Ponsel (bingkai bergulir): jarak antargigi tetap agar chip kode 12px gigi bersebelahan tidak bertumpuk.
            gaps: rows.map(() => (space?.mobile ? MOBILE_GAP_MM : 0)),
            mixed,
        };
    }

    const sizing = archUnits(archSizingRows(rows, mixed, focused), flagRows);
    // Saat probing, keterangan baris titik disembunyikan → ruang kirinya ikut dilepas.
    const legendPx = (flagRows || mixed) && !focused ? FLAG_LEGEND_PX : 0;
    const inner = space.width - INNER_PAD_PX - legendPx;
    const byWidth = (inner * (focused ? FILL_FOCUS : FILL)) / units.widthMm;
    const byHeight = (space.height - sizing.fixedPx) / sizing.heightMm;
    // Lebar menang mutlak (desktop tanpa scroll horizontal); batas minimum hanya menahan tinggi — bila layar
    // pendek, halaman boleh digulir vertikal, bukan gigi diperkecil di bawah batas atau grafik dipotong ke samping.
    const mm = Math.min(MAX_MM, byWidth, Math.max(byHeight, MIN_MM));

    return {
        units,
        mm: Math.floor(mm * 100) / 100,
        gaps: archGaps(rows, inner, mm),
        mixed,
    };
}
