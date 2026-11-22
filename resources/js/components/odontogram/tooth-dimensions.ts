/**
 * Ukuran per tipe gigi (mm): lebar, tinggi mahkota, kedalaman, leher, panjang akar, dan letak akar. Proporsi rata-rata,
 * dibulatkan; cukup untuk membedakan bentuk tiap tipe. Gigi rahang atas dan bawah, permanen dan susu, berurutan per posisi FDI.
 */

export type Jaw = 'upper' | 'lower';

export type ToothKind =
    | 'central'
    | 'lateral'
    | 'canine'
    | 'premolar'
    | 'molar'
    | 'primaryMolar';

export type ToothRoot = {
    from: number;
    to: number;
    apex: number;
    length: number;
    back?: boolean;
};

export type ToothSpec = {
    kind: ToothKind;
    /** Lebar mahkota mesiodistal, tinggi mahkota, kedalaman bukolingual (mm). */
    width: number;
    crown: number;
    depth: number;
    /** Lebar leher (mm). */
    neck: number;
    root: number;
    roots: ToothRoot[];
    cusps?: number;
};

const single = (apex = 0.56): ToothRoot[] => [
    { from: 0, to: 1, apex, length: 1 },
];

/** Proporsi rata-rata (mm), dibulatkan; cukup untuk membedakan bentuk tiap tipe. */
const PERMANENT: Record<Jaw, ToothSpec[]> = {
    upper: [
        {
            kind: 'central',
            width: 8.6,
            crown: 10.5,
            depth: 7,
            neck: 6.4,
            root: 13,
            roots: single(),
        },
        {
            kind: 'lateral',
            width: 6.6,
            crown: 9,
            depth: 6,
            neck: 4.8,
            root: 13,
            roots: single(0.6),
        },
        {
            kind: 'canine',
            width: 7.6,
            crown: 10,
            depth: 8,
            neck: 5.6,
            root: 17,
            roots: single(0.58),
        },
        {
            kind: 'premolar',
            width: 7,
            crown: 8.5,
            depth: 9,
            neck: 5,
            root: 14,
            roots: [
                { from: 0.05, to: 1, apex: 0.6, length: 0.94, back: true },
                { from: 0, to: 0.95, apex: 0.4, length: 1 },
            ],
        },
        {
            kind: 'premolar',
            width: 6.6,
            crown: 8.5,
            depth: 9,
            neck: 5,
            root: 14,
            roots: single(0.55),
        },
        {
            kind: 'molar',
            width: 10.2,
            crown: 7.5,
            depth: 11,
            neck: 8,
            root: 12.5,
            cusps: 2,
            roots: [
                { from: 0.25, to: 0.8, apex: 0.52, length: 1.04, back: true },
                { from: 0, to: 0.55, apex: 0.16, length: 0.95 },
                { from: 0.48, to: 1, apex: 0.86, length: 0.86 },
            ],
        },
        {
            kind: 'molar',
            width: 9,
            crown: 7,
            depth: 11,
            neck: 7,
            root: 12,
            cusps: 2,
            roots: [
                { from: 0.25, to: 0.8, apex: 0.56, length: 1, back: true },
                { from: 0, to: 0.6, apex: 0.26, length: 0.95 },
                { from: 0.45, to: 1, apex: 0.8, length: 0.86 },
            ],
        },
        {
            kind: 'molar',
            width: 8.5,
            crown: 6.5,
            depth: 10,
            neck: 6.5,
            root: 11,
            cusps: 2,
            roots: [{ from: 0, to: 1, apex: 0.62, length: 1 }],
        },
    ],
    lower: [
        {
            kind: 'central',
            width: 5,
            crown: 9,
            depth: 6,
            neck: 3.6,
            root: 12.5,
            roots: single(0.52),
        },
        {
            kind: 'lateral',
            width: 5.5,
            crown: 9.5,
            depth: 6.4,
            neck: 3.8,
            root: 14,
            roots: single(0.54),
        },
        {
            kind: 'canine',
            width: 7,
            crown: 11,
            depth: 7.6,
            neck: 5.4,
            root: 16,
            roots: single(0.58),
        },
        {
            kind: 'premolar',
            width: 7,
            crown: 8.5,
            depth: 7.6,
            neck: 5,
            root: 14,
            roots: single(0.56),
        },
        {
            kind: 'premolar',
            width: 7,
            crown: 8,
            depth: 8.2,
            neck: 5,
            root: 14.5,
            roots: single(0.56),
        },
        {
            kind: 'molar',
            width: 11,
            crown: 7.5,
            depth: 10.4,
            neck: 9,
            root: 14,
            cusps: 3,
            roots: [
                { from: 0, to: 0.52, apex: 0.2, length: 1 },
                { from: 0.5, to: 1, apex: 0.82, length: 0.92 },
            ],
        },
        {
            kind: 'molar',
            width: 10.5,
            crown: 7,
            depth: 10,
            neck: 8.5,
            root: 13,
            cusps: 2,
            roots: [
                { from: 0, to: 0.55, apex: 0.26, length: 1 },
                { from: 0.48, to: 1, apex: 0.8, length: 0.92 },
            ],
        },
        {
            kind: 'molar',
            width: 10,
            crown: 6.5,
            depth: 9.6,
            neck: 8,
            root: 11,
            cusps: 2,
            roots: [{ from: 0, to: 1, apex: 0.62, length: 1 }],
        },
    ],
};

const PRIMARY: Record<Jaw, ToothSpec[]> = {
    upper: [
        {
            kind: 'central',
            width: 6.5,
            crown: 6,
            depth: 5,
            neck: 5,
            root: 10,
            roots: single(),
        },
        {
            kind: 'lateral',
            width: 5.1,
            crown: 5.6,
            depth: 4.5,
            neck: 3.8,
            root: 11,
            roots: single(0.58),
        },
        {
            kind: 'canine',
            width: 7,
            crown: 6.5,
            depth: 7,
            neck: 5,
            root: 13,
            roots: single(0.56),
        },
        {
            kind: 'primaryMolar',
            width: 7.3,
            crown: 5.1,
            depth: 8.5,
            neck: 5.4,
            root: 10,
            cusps: 2,
            roots: [
                { from: 0.25, to: 0.8, apex: 0.55, length: 1, back: true },
                { from: 0, to: 0.5, apex: 0.02, length: 0.92 },
                { from: 0.5, to: 1, apex: 0.98, length: 0.86 },
            ],
        },
        {
            kind: 'primaryMolar',
            width: 8.2,
            crown: 5.7,
            depth: 10,
            neck: 6.2,
            root: 11.5,
            cusps: 2,
            roots: [
                { from: 0.25, to: 0.8, apex: 0.55, length: 1, back: true },
                { from: 0, to: 0.5, apex: 0.0, length: 0.92 },
                { from: 0.5, to: 1, apex: 1, length: 0.86 },
            ],
        },
    ],
    lower: [
        {
            kind: 'central',
            width: 4.2,
            crown: 5,
            depth: 4,
            neck: 3.2,
            root: 9,
            roots: single(0.52),
        },
        {
            kind: 'lateral',
            width: 4.1,
            crown: 5.2,
            depth: 4,
            neck: 3.2,
            root: 10,
            roots: single(0.54),
        },
        {
            kind: 'canine',
            width: 5,
            crown: 6,
            depth: 4.8,
            neck: 3.8,
            root: 11.5,
            roots: single(0.56),
        },
        {
            kind: 'primaryMolar',
            width: 7.7,
            crown: 6,
            depth: 7,
            neck: 6,
            root: 9.8,
            cusps: 2,
            roots: [
                { from: 0, to: 0.5, apex: 0.02, length: 1 },
                { from: 0.5, to: 1, apex: 0.98, length: 0.92 },
            ],
        },
        {
            kind: 'primaryMolar',
            width: 9.9,
            crown: 5.5,
            depth: 8.7,
            neck: 7.4,
            root: 10,
            cusps: 3,
            roots: [
                { from: 0, to: 0.5, apex: 0, length: 1 },
                { from: 0.5, to: 1, apex: 1, length: 0.92 },
            ],
        },
    ],
};

/** Batas ukuran kerangka bersama per set (satuan 0,1 mm). */
export type FrameLimits = {
    rootMax: number;
    crownMax: number;
    depthMax: number;
};

/** Margin kerangka gambar (satuan 0,1 mm). */
export const PAD = 4;

/** Kerangka bersama per set agar garis leher (CEJ) dan baris oklusal sejajar di grafik (satuan 0,1 mm). */
const FRAME: Record<'permanent' | 'primary', FrameLimits> = {
    permanent: { rootMax: 175, crownMax: 115, depthMax: 115 },
    primary: { rootMax: 135, crownMax: 70, depthMax: 100 },
};

export const toothFrameLimits = (primary: boolean): FrameLimits =>
    FRAME[primary ? 'primary' : 'permanent'];

export const TOOTH_NAMES = [
    'Insisivus sentral',
    'Insisivus lateral',
    'Kaninus',
    'Premolar pertama',
    'Premolar kedua',
    'Molar pertama',
    'Molar kedua',
    'Molar ketiga',
];

export const PRIMARY_TOOTH_NAMES = [
    'Insisivus sentral susu',
    'Insisivus lateral susu',
    'Kaninus susu',
    'Molar pertama susu',
    'Molar kedua susu',
];

export function toothSpec(tooth: {
    primary: boolean;
    jaw: Jaw;
    position: number;
}): ToothSpec {
    return (tooth.primary ? PRIMARY : PERMANENT)[tooth.jaw][tooth.position - 1];
}
