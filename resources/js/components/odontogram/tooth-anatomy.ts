import type { DetailLineFrame } from '@/components/odontogram/tooth-detail-lines';
import {
    PAD,
    PRIMARY_TOOTH_NAMES,
    TOOTH_NAMES,
    toothFrameLimits,
    toothSpec,
} from '@/components/odontogram/tooth-dimensions';
import { occlusalGeometry } from '@/components/odontogram/tooth-occlusal';
import { profileGeometry } from '@/components/odontogram/tooth-profile';
import type { Pt } from '@/components/odontogram/periodontal-path';

/**
 * Geometri gigi: path SVG prosedural per TIPE gigi × tampak (bukal, oklusal, lingual),
 * digambar ulang dari proporsi anatomi rata-rata (mm), bukan dijiplak dari gambar referensi. Satuan = 0,1 mm.
 *
 * Kerangka kanonik: gigi rahang atas kuadran 2 — tampak bukal/lingual akar ke atas, mahkota ke bawah, mesial di kiri;
 * tampak oklusal bukal di atas, mesial di kiri. Kuadran lain dicerminkan lewat pemetaan titik (bukan transform), agar arah
 * cahaya gradien tetap sama di semua gigi.
 */

export type ToothView = 'buccal' | 'occlusal' | 'lingual';

export const SURFACE_KEYS = [
    'mesial',
    'distal',
    'occlusal',
    'buccal',
    'lingual',
    'root',
    'cervical_buccal',
    'cervical_lingual',
    'class_four_mesial',
    'class_four_distal',
] as const;

export type SurfaceKey = (typeof SURFACE_KEYS)[number];

export type ToothInfo = {
    number: number;
    quadrant: number;
    position: number;
    primary: boolean;
    jaw: 'upper' | 'lower';
    /** Sisi pasien; sisi kanan pasien tampil di kiri layar. */
    side: 'right' | 'left';
    anterior: boolean;
    name: string;
};

/** Anterior = posisi 1–3 (insisivus dan kaninus). */
const LAST_ANTERIOR_POSITION = 3;

/** Kuadran gigi susu dimulai dari 5 (51–85). */
const FIRST_PRIMARY_QUADRANT = 5;

/** Selisih nomor kuadran susu terhadap kuadran permanen yang sepadan (5 → 1). */
const PRIMARY_QUADRANT_OFFSET = 4;

export function toothInfo(number: number): ToothInfo {
    const quadrant = Math.floor(number / 10);
    const position = number % 10;
    const primary = quadrant >= FIRST_PRIMARY_QUADRANT;
    const permanentQuadrant = primary
        ? quadrant - PRIMARY_QUADRANT_OFFSET
        : quadrant;
    const jaw = permanentQuadrant <= 2 ? 'upper' : 'lower';
    const side =
        permanentQuadrant === 1 || permanentQuadrant === 4 ? 'right' : 'left';
    const base =
        (primary ? PRIMARY_TOOTH_NAMES : TOOTH_NAMES)[position - 1] ?? 'Gigi';

    return {
        number,
        quadrant,
        position,
        primary,
        jaw,
        side,
        anterior: position <= LAST_ANTERIOR_POSITION,
        name: `${base} ${side === 'right' ? 'kanan' : 'kiri'} ${jaw === 'upper' ? 'atas' : 'bawah'}`,
    };
}

/** Ukuran kerangka per set (mm), untuk menghitung tinggi baris grafik dan letak garis gusi. */
export function toothFrameMm(primary: boolean) {
    const frame = toothFrameLimits(primary);

    return {
        /** Tinggi gambar tampak bukal/lingual. */
        profile: (PAD * 2 + frame.rootMax + frame.crownMax) / 10,
        /** Tinggi gambar tampak oklusal. */
        occlusal: (PAD * 2 + frame.depthMax) / 10,
        /** Jarak garis leher (CEJ) dari tepi akar gambar tampak bukal. */
        cervical: (PAD + frame.rootMax) / 10,
    };
}

/** Lebar leher gigi (mm) — dipakai garis gusi grafik (puncak landai selebar leher). */
export function toothNeckMm(number: number): number {
    return toothSpec(toothInfo(number)).neck;
}

/** Lebar mahkota (mm) — dipakai grafik untuk lebar kolom gigi. */
export function toothWidthMm(number: number): number {
    return toothSpec(toothInfo(number)).width;
}

export type ToothGeometry = {
    width: number;
    height: number;
    /** Lebar kerangka dalam mm (untuk ukuran tampilan). */
    widthMm: number;
    crown: string;
    roots: { d: string; back: boolean }[];
    details: { d: string; kind: 'groove' | 'ridge' | 'fossa' }[];
    cusps: { cx: number; cy: number; r: number }[];
    regions: Partial<Record<SurfaceKey, string>>;
    /** Kerangka, garis gusi normal, dan skala mm untuk tampak bukal/lingual. */
    lines: {
        gum: string;
        scale: string[];
        frame: DetailLineFrame;
    } | null;
    /** Garis kanal di tiap akar (penanda perawatan saluran akar), koordinat kerangka. */
    canals: string[];
    /** Arah pudar akar di layar detail (transparan → penuh). */
    fade: { x1: number; y1: number; x2: number; y2: number } | null;
    /** Bagian akar (mm) yang dipudarkan penuh di layar detail; dipakai untuk margin negatif. */
    hiddenRoot: number;
    /** Gradien leher (CEJ → mahkota) dan ujung akar, dalam koordinat kerangka. */
    cervical: { x1: number; y1: number; x2: number; y2: number } | null;
    apex: { x1: number; y1: number; x2: number; y2: number } | null;
    highlight: {
        cx: number;
        cy: number;
        rx: number;
        ry: number;
        rotate: number;
    };
    /** Titik tengah mahkota (untuk animasi dan penanda). */
    crownCenter: Pt;
};

const cache = new Map<string, ToothGeometry>();

/**
 * Geometri satu gigi untuk satu tampak. `flipY` = mahkota menghadap ke atas (akar ke bawah) untuk tampak bukal/lingual, atau
 * bukal di bawah untuk tampak oklusal.
 */
export function toothGeometry(
    number: number,
    view: ToothView,
    flipY: boolean,
): ToothGeometry {
    const key = `${number}-${view}-${flipY}`;
    const cached = cache.get(key);

    if (cached !== undefined) {
        return cached;
    }

    const info = toothInfo(number);
    const spec = toothSpec(info);
    const limits = toothFrameLimits(info.primary);
    const width = spec.width * 10 + PAD * 2;
    // Kanonik = kuadran 2/6 (mesial di kiri). Sisi kanan pasien tampil di kiri layar → dicerminkan. Tampak lingual dilihat
    // dari dalam mulut → mesial/distal bertukar sisi.
    const mirrorX = (info.side === 'right') !== (view === 'lingual');
    const result =
        view === 'occlusal'
            ? occlusalGeometry({
                  spec,
                  jaw: info.jaw,
                  anterior: info.anterior,
                  width,
                  height: limits.depthMax + PAD * 2,
                  mirrorX,
                  flipY,
              })
            : profileGeometry({
                  spec,
                  anterior: info.anterior,
                  view,
                  width,
                  limits,
                  mirrorX,
                  flipY,
              });

    cache.set(key, result);

    return result;
}
