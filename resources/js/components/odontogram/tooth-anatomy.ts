import { DETAIL_SCALE_STEP_MM } from '@/components/odontogram/tooth-detail-lines';
import type { DetailLineFrame } from '@/components/odontogram/tooth-detail-lines';
import {
    mapPath,
    pathD,
    screenDepths,
    smoothPath,
} from '@/components/odontogram/periodontal-path';
import type { LinePath, Pt } from '@/components/odontogram/periodontal-path';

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

type Kind =
    | 'central'
    | 'lateral'
    | 'canine'
    | 'premolar'
    | 'molar'
    | 'primaryMolar';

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

type Root = {
    from: number;
    to: number;
    apex: number;
    length: number;
    back?: boolean;
};

type Spec = {
    kind: Kind;
    /** Lebar mahkota mesiodistal, tinggi mahkota, kedalaman bukolingual (mm). */
    width: number;
    crown: number;
    depth: number;
    /** Lebar leher (mm). */
    neck: number;
    root: number;
    roots: Root[];
    cusps?: number;
};

const single = (apex = 0.56): Root[] => [{ from: 0, to: 1, apex, length: 1 }];

/** Proporsi rata-rata (mm), dibulatkan; cukup untuk membedakan bentuk tiap tipe. */
const PERMANENT: Record<'upper' | 'lower', Spec[]> = {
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

const PRIMARY: Record<'upper' | 'lower', Spec[]> = {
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

/** Kerangka bersama per set agar garis leher (CEJ) dan baris oklusal sejajar di grafik (satuan 0,1 mm). */
const PAD = 4;
const FRAME = {
    permanent: { rootMax: 175, crownMax: 115, depthMax: 115 },
    primary: { rootMax: 135, crownMax: 70, depthMax: 100 },
};

const flipFor =
    (frame: DetailLineFrame) =>
    ([x, y]: Pt): Pt => [x, frame.flipY ? frame.height - y : y];

/**
 * Garis gusi merah layar detail: datar di luar gigi, lekuk landai ke arah akar selebar leher. `recession` (mm, urutan
 * [distal, tengah, mesial]) menggeser lekuk ke arah akar di situs itu; susunan titik tetap sama agar bentuk
 * bisa beranimasi.
 */
export function detailGumPath(
    frame: DetailLineFrame,
    recession?: number[],
): LinePath {
    const { width, yC, neckHalf, reach } = frame;
    const flat = yC + 8;
    const dip = yC - 14;
    const mid = width / 2;
    const half = (flat + dip) / 2;
    const [left, middle, right] = screenDepths(
        recession,
        frame.mesialLeft,
        0,
    ).map((value) => value * 10);

    return mapPath(
        smoothPath(
            [
                [-reach, flat],
                [mid - neckHalf * 1.6, flat],
                [mid - neckHalf * 0.95, half - left * 0.7],
                [mid - neckHalf * 0.3, dip - left * 0.4 - middle * 0.6],
                [mid + neckHalf * 0.3, dip - right * 0.4 - middle * 0.6],
                [mid + neckHalf * 0.95, half - right * 0.7],
                [mid + neckHalf * 1.6, flat],
                [width + reach, flat],
            ],
            true,
        ),
        flipFor(frame),
    );
}

/**
 * Garis dasar poket bertemu garis gusi di luar gigi. Di badan gigi, kurva mengikuti kedalaman tiap situs
 * di bawah lekuk garis gusi. Pemanggil hanya menampilkan garis ini pada sisi yang punya data.
 */
export function detailBonePath(
    frame: DetailLineFrame,
    sites: number[] | undefined,
    recession?: number[],
): LinePath {
    const { width, yC, neckHalf, reach } = frame;
    const flat = yC + 8;
    const dip = yC - 14;
    const mid = width / 2;
    const [left, middle, right] = screenDepths(sites, frame.mesialLeft);
    const [recLeft, recMiddle, recRight] = screenDepths(
        recession,
        frame.mesialLeft,
        0,
    );
    const deep = (depth: number, rec: number) => dip - (depth + rec) * 10;

    // Bentuk U melandai dari garis gusi untuk memperlihatkan dasar poket yang lebar.
    return mapPath(
        smoothPath(
            [
                [-reach, flat],
                [mid - neckHalf * 2.1, flat],
                [mid - neckHalf * 1.35, (flat + deep(left, recLeft)) / 2 + 4],
                [mid - neckHalf * 0.6, deep(left * 0.88, recLeft)],
                [mid, deep(middle, recMiddle)],
                [mid + neckHalf * 0.6, deep(right * 0.88, recRight)],
                [mid + neckHalf * 1.35, (flat + deep(right, recRight)) / 2 + 4],
                [mid + neckHalf * 2.1, flat],
                [width + reach, flat],
            ],
            true,
        ),
        flipFor(frame),
    );
}

/**
 * letak angka kedalaman poket tiga situs (urutan layar kiri → kanan) — di tengah area biru pada tiap situs
 * (antara garis merah dan garis biru), sehingga angka selalu berada di area yang tampak. Jarak antarangka minimal 2,2 mm
 * (gigi berleher sempit).
 */
export function detailDepthLabelPoints(
    frame: DetailLineFrame,
    sites: number[],
    recession?: number[],
): Pt[] {
    const { width, yC, neckHalf } = frame;
    const dip = yC - 14;
    const depths = screenDepths(sites, frame.mesialLeft);
    const recessions = screenDepths(recession, frame.mesialLeft, 0);
    const spacing = Math.max(neckHalf * 0.6, 22);

    return [-1, 0, 1].map((side, index) =>
        flipFor(frame)([
            width / 2 + side * spacing,
            dip - (recessions[index] + depths[index] / 2) * 10,
        ]),
    );
}

/** panjang garis datar di luar ujung kurva layar detail (satuan gambar 0,1 mm). */
const DETAIL_LINE_LEAD = 15;

/** Jumlah garis skala: 2, 4, 6, 8, 10 mm. */
const DETAIL_SCALE_COUNT = 5;

/**
 * tingkat garis skala layar detail — `mm` dihitung dari leher gigi (titik terdalam lekuk garis merah tanpa
 * resesi, tempat garis biru diukur) ke arah akar, sehingga dasar poket di tengah terbaca langsung pada skala bila resesi 0.
 * `y` dalam satuan gambar (sudah dibalik untuk tampak lingual).
 */
export function detailScaleLevels(
    frame: Pick<DetailLineFrame, 'yC' | 'height' | 'flipY'>,
): { mm: number; y: number }[] {
    const neck = frame.yC - 14;

    return Array.from({ length: DETAIL_SCALE_COUNT }, (_, index) => {
        const mm = (index + 1) * DETAIL_SCALE_STEP_MM;
        const y = neck - mm * 10;

        return { mm, y: frame.flipY ? frame.height - y : y };
    });
}

/** Ukuran kerangka per set (mm), untuk menghitung tinggi baris grafik dan letak garis gusi. */
export function toothFrameMm(primary: boolean) {
    const frame = FRAME[primary ? 'primary' : 'permanent'];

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
    return spec(toothInfo(number)).neck;
}

const NAMES = [
    'Insisivus sentral',
    'Insisivus lateral',
    'Kaninus',
    'Premolar pertama',
    'Premolar kedua',
    'Molar pertama',
    'Molar kedua',
    'Molar ketiga',
];
const PRIMARY_NAMES = [
    'Insisivus sentral susu',
    'Insisivus lateral susu',
    'Kaninus susu',
    'Molar pertama susu',
    'Molar kedua susu',
];

export function toothInfo(number: number): ToothInfo {
    const quadrant = Math.floor(number / 10);
    const position = number % 10;
    const primary = quadrant >= 5;
    const q = primary ? quadrant - 4 : quadrant;
    const jaw = q <= 2 ? 'upper' : 'lower';
    const side = q === 1 || q === 4 ? 'right' : 'left';
    const base = (primary ? PRIMARY_NAMES : NAMES)[position - 1] ?? 'Gigi';

    return {
        number,
        quadrant,
        position,
        primary,
        jaw,
        side,
        anterior: position <= 3,
        name: `${base} ${side === 'right' ? 'kanan' : 'kiri'} ${jaw === 'upper' ? 'atas' : 'bawah'}`,
    };
}

function spec(info: ToothInfo): Spec {
    return (info.primary ? PRIMARY : PERMANENT)[info.jaw][info.position - 1];
}

/** Lebar mahkota (mm) — dipakai grafik untuk lebar kolom gigi. */
export function toothWidthMm(number: number): number {
    return spec(toothInfo(number)).width;
}

/** Sebutan permukaan oklusal sesuai tipe gigi (anterior = insisal). */
type Map = (point: Pt) => Pt;

const r1 = (value: number) => Math.round(value * 10) / 10;

/** Penyusun path dengan pemetaan titik (cermin kuadran). */
function pathBuilder(map: Map) {
    const parts: string[] = [];
    const p = (point: Pt) => {
        const [x, y] = map(point);

        return `${r1(x)} ${r1(y)}`;
    };

    return {
        M(point: Pt) {
            parts.push(`M${p(point)}`);
        },
        L(point: Pt) {
            parts.push(`L${p(point)}`);
        },
        Q(c: Pt, point: Pt) {
            parts.push(`Q${p(c)} ${p(point)}`);
        },
        C(c1: Pt, c2: Pt, point: Pt) {
            parts.push(`C${p(c1)} ${p(c2)} ${p(point)}`);
        },
        Z() {
            parts.push('Z');
        },
        toString() {
            return parts.join('');
        },
    };
}

function ellipse(map: Map, center: Pt, rx: number, ry: number): string {
    const [cx, cy] = map(center);

    return `M${r1(cx - rx)} ${r1(cy)}A${r1(rx)} ${r1(ry)} 0 1 0 ${r1(cx + rx)} ${r1(cy)}A${r1(rx)} ${r1(ry)} 0 1 0 ${r1(cx - rx)} ${r1(cy)}Z`;
}

/** Bentuk tertutup dari titik relatif (dipotong ke mahkota saat digambar; tepi luar boleh keluar mahkota). */
function closedShape(
    map: Map,
    to: (point: Pt) => Pt,
    start: Pt,
    segments: Seg[],
): string {
    const path = pathBuilder(map);

    path.M(to(start));

    for (const [c1, c2, point] of segments) {
        path.C(to(c1), to(c2), to(point));
    }

    path.Z();

    return path.toString();
}

const line = (a: Pt, b: Pt): Seg => [
    [a[0] + (b[0] - a[0]) / 3, a[1] + (b[1] - a[1]) / 3],
    [a[0] + ((b[0] - a[0]) * 2) / 3, a[1] + ((b[1] - a[1]) * 2) / 3],
    b,
];

/** Bulan sabit di sisi kiri (x relatif 0) setinggi `top`–`bottom`; `depth` = seberapa jauh masuk ke tengah. */
const crescentLeft = (
    top: number,
    bottom: number,
    depth: number,
): [Pt, Seg[]] => [
    [-0.15, top],
    [
        [
            [depth, top + (bottom - top) * 0.2],
            [depth, top + (bottom - top) * 0.8],
            [-0.15, bottom],
        ],
        [
            [-0.35, bottom - (bottom - top) * 0.3],
            [-0.35, top + (bottom - top) * 0.3],
            [-0.15, top],
        ],
    ],
];

const mirrorShape = ([start, segs]: [Pt, Seg[]]): [Pt, Seg[]] => [
    [1 - start[0], start[1]],
    segs.map((seg) => seg.map(([x, y]) => [1 - x, y]) as Seg),
];

/** Segmen tepi mahkota (relatif: x terhadap lebar, y terhadap tinggi mahkota dari CEJ) dari mesial ke distal. */
type Seg = [Pt, Pt, Pt];

function crownEdge(
    kind: Kind,
    cusps: number,
    a: number,
    b: number,
    lingual: boolean,
): Seg[] {
    const mesialSide: Seg = [
        [a - 0.03, 0.15],
        [-0.02, 0.35],
        [0, 0.55],
    ];
    const distalSide: Seg = [
        [1.02, 0.35],
        [b + 0.04, 0.15],
        [b, 0],
    ];

    if (kind === 'central' || kind === 'lateral') {
        const round = kind === 'lateral' ? 0.1 : 0.04;

        return [
            [
                [a - 0.02, 0.15],
                [-0.02, 0.45],
                [0, 0.7],
            ],
            [
                [0.01, 0.85],
                [0.02, 0.96],
                [0.06 + round / 2, 0.99],
            ],
            [
                [0.35, 1.02],
                [0.65, 1.01],
                [0.9 - round, 0.97 - round / 2],
            ],
            [
                [0.97, 0.95 - round],
                [1, 0.88 - round],
                [1, 0.72 - round / 2],
            ],
            [
                [1, 0.45],
                [b + 0.03, 0.15],
                [b, 0],
            ],
        ];
    }

    if (kind === 'canine') {
        return [
            [
                [a - 0.03, 0.15],
                [-0.02, 0.4],
                [0.01, 0.62],
            ],
            [
                [0.03, 0.75],
                [0.08, 0.8],
                [0.14, 0.84],
            ],
            [
                [0.28, 0.9],
                [0.4, 1],
                [0.46, 1],
            ],
            [
                [0.55, 1],
                [0.75, 0.86],
                [0.9, 0.78],
            ],
            [
                [0.98, 0.72],
                [1, 0.65],
                [1, 0.55],
            ],
            [
                [1, 0.35],
                [b + 0.03, 0.12],
                [b, 0],
            ],
        ];
    }

    if (kind === 'premolar' || (lingual && cusps < 3 && kind !== 'molar')) {
        const tip = lingual ? 0.92 : 1;

        return [
            mesialSide,
            [
                [0.02, 0.7],
                [0.1, 0.8],
                [0.2, 0.86 * tip],
            ],
            [
                [0.32, 0.93 * tip],
                [0.42, tip],
                [0.5, tip],
            ],
            [
                [0.58, tip],
                [0.68, 0.93 * tip],
                [0.8, 0.86 * tip],
            ],
            [
                [0.9, 0.8],
                [0.98, 0.7],
                [1, 0.55],
            ],
            distalSide,
        ];
    }

    const count = lingual ? 2 : cusps;
    const segments: Seg[] = [
        [
            [a - 0.04, 0.12],
            [-0.02, 0.3],
            [0, 0.5],
        ],
        [
            [0.01, 0.7],
            [0.04, 0.82],
            [0.1, 0.9],
        ],
    ];
    const start = 0.1;
    const end = 0.92;
    const step = (end - start) / count;

    for (let index = 0; index < count; index++) {
        const left = start + step * index;
        const tip = left + step / 2;
        const right = left + step;
        const height = lingual && index === count - 1 ? 0.9 : 0.99;

        segments.push([
            [left + step * 0.12, index === 0 ? 0.95 : 0.94],
            [tip - step * 0.3, height],
            [tip, height],
        ]);
        segments.push(
            index === count - 1
                ? [
                      [tip + step * 0.25, height],
                      [right - step * 0.05, 0.92],
                      [0.96, 0.8],
                  ]
                : [
                      [tip + step * 0.3, height],
                      [right - step * 0.12, 0.94],
                      [right, 0.935],
                  ],
        );
    }

    segments.push([
        [1, 0.7],
        [1.01, 0.6],
        [1, 0.48],
    ]);
    segments.push([
        [0.99, 0.3],
        [b + 0.04, 0.12],
        [b, 0],
    ]);

    return segments;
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
    const s = spec(info);
    const frame = FRAME[info.primary ? 'primary' : 'permanent'];
    const W = s.width * 10;
    const width = W + PAD * 2;
    // Kanonik = kuadran 2/6 (mesial di kiri). Sisi kanan pasien tampil di kiri layar → dicerminkan. Tampak lingual dilihat
    // dari dalam mulut → mesial/distal bertukar sisi.
    const mirrorX = (info.side === 'right') !== (view === 'lingual');
    const result =
        view === 'occlusal'
            ? occlusalGeometry(
                  info,
                  s,
                  width,
                  frame.depthMax + PAD * 2,
                  mirrorX,
                  flipY,
              )
            : profileGeometry(info, s, view, width, frame, mirrorX, flipY);

    cache.set(key, result);

    return result;
}

function profileGeometry(
    info: ToothInfo,
    s: Spec,
    view: 'buccal' | 'lingual',
    width: number,
    frame: (typeof FRAME)['permanent'],
    mirrorX: boolean,
    flipY: boolean,
): ToothGeometry {
    const W = s.width * 10;
    const H = s.crown * 10;
    const R = s.root * 10;
    const height = PAD * 2 + frame.rootMax + frame.crownMax;
    const yC = PAD + frame.rootMax;
    const lingual = view === 'lingual';
    // Tampak lingual sedikit lebih sempit (konvergensi lingual).
    const squeeze = lingual ? 0.94 : 1;
    const toX = (rx: number) => PAD + W / 2 + (rx - 0.5) * W * squeeze;
    const map: Map = ([x, y]) => [
        mirrorX ? width - x : x,
        flipY ? height - y : y,
    ];
    const crownPt = ([rx, ry]: Pt): Pt => [toX(rx), yC + ry * H];
    const a = 0.5 - s.neck / s.width / 2;
    const b = 0.5 + s.neck / s.width / 2;

    const crown = pathBuilder(map);
    crown.M(crownPt([a, 0]));

    for (const [c1, c2, point] of crownEdge(
        s.kind,
        s.cusps ?? 2,
        a,
        b,
        lingual,
    )) {
        crown.C(crownPt(c1), crownPt(c2), crownPt(point));
    }

    crown.Q(crownPt([0.5, -0.12]), crownPt([a, 0]));
    crown.Z();

    const neckX = (t: number) => toX(a + (b - a) * t);
    const roots = s.roots.map((root) => {
        const path = pathBuilder(map);
        const left = neckX(root.from);
        const right = neckX(root.to);
        const apexX = toX(root.apex);
        const length = R * root.length;
        const tip = Math.max(5, (right - left) * 0.12);
        const top = yC - length;

        path.M([left, yC + 6]);
        path.C(
            [left - 2, yC - length * 0.35],
            [apexX - tip * 1.8, yC - length * 0.78],
            [apexX - tip, top + tip * 0.6],
        );
        path.Q([apexX, top - tip * 0.6], [apexX + tip, top + tip * 0.6]);
        path.C(
            [apexX + tip * 1.8, yC - length * 0.78],
            [right + 2, yC - length * 0.35],
            [right, yC + 6],
        );
        path.Z();

        return { d: path.toString(), back: root.back === true };
    });

    // Kanal akar: dari ruang pulpa (sedikit di sisi mahkota CEJ) ke dekat ujung tiap akar.
    const canals = s.roots.map((root) => {
        const path = pathBuilder(map);
        const neckMid = (neckX(root.from) + neckX(root.to)) / 2;
        const apexX = toX(root.apex);
        const top = yC - R * root.length;

        path.M([neckMid, yC + 14]);
        path.C(
            [neckMid, yC - R * root.length * 0.35],
            [apexX + (neckMid - apexX) * 0.2, top + R * 0.25],
            [apexX, top + 12],
        );

        return path.toString();
    });

    const details: ToothGeometry['details'] = [];
    const cusps: ToothGeometry['cusps'] = [];

    if (lingual && info.anterior) {
        // Singulum (tonjolan dekat leher) + fosa lingual (cekungan) + tepi marginal.
        details.push({
            kind: 'fossa',
            d: ellipse(map, crownPt([0.5, 0.58]), W * 0.2, H * 0.24),
        });
        details.push({
            kind: 'ridge',
            d: ellipse(map, crownPt([0.5, 0.2]), W * 0.2, H * 0.12),
        });
    }

    if (!lingual && (s.kind === 'molar' || s.kind === 'primaryMolar')) {
        const groove = pathBuilder(map);
        const count = s.cusps ?? 2;

        for (let index = 1; index < count; index++) {
            const x = 0.1 + (0.82 / count) * index;

            groove.M(crownPt([x, 0.86]));
            groove.C(
                crownPt([x - 0.01, 0.75]),
                crownPt([x + 0.02, 0.6]),
                crownPt([x, 0.5]),
            );
        }

        details.push({ kind: 'groove', d: groove.toString() });
    }

    if (!lingual && info.anterior) {
        // Lobus labial samar (dua alur vertikal halus).
        const lobe = pathBuilder(map);

        lobe.M(crownPt([0.36, 0.9]));
        lobe.C(
            crownPt([0.35, 0.7]),
            crownPt([0.37, 0.5]),
            crownPt([0.4, 0.35]),
        );
        lobe.M(crownPt([0.64, 0.9]));
        lobe.C(
            crownPt([0.65, 0.7]),
            crownPt([0.63, 0.5]),
            crownPt([0.6, 0.35]),
        );
        details.push({ kind: 'ridge', d: lobe.toString() });
    }

    const near = lingual ? 'lingual' : 'buccal';
    const edge = info.anterior ? 0.8 : 0.76;
    const mesial = crescentLeft(0.14, 0.96, 0.3);
    const regions: ToothGeometry['regions'] = {
        // Pita tepi insisal/oklusal mengikuti lengkung tepi mahkota.
        occlusal: closedShape(
            map,
            crownPt,
            [-0.15, edge],
            [
                [
                    [0.25, edge + 0.08],
                    [0.75, edge + 0.08],
                    [1.15, edge],
                ],
                line([1.15, edge], [1.15, 1.3]),
                line([1.15, 1.3], [-0.15, 1.3]),
                line([-0.15, 1.3], [-0.15, edge]),
            ],
        ),
        mesial: closedShape(map, crownPt, ...mesial),
        distal: closedShape(map, crownPt, ...mirrorShape(mesial)),
        // Bercak di tengah mahkota (sepertiga tengah–servikal).
        [near]: ellipse(map, crownPt([0.5, 0.44]), W * 0.25, H * 0.27),
        // pita servikal di dekat leher (CEJ) sisi tampak ini.
        [lingual ? 'cervical_lingual' : 'cervical_buccal']: closedShape(
            map,
            crownPt,
            [-0.15, -0.12],
            [
                line([-0.15, -0.12], [1.15, -0.12]),
                line([1.15, -0.12], [1.15, 0.17]),
                [
                    [0.75, 0.25],
                    [0.25, 0.25],
                    [-0.15, 0.17],
                ],
                line([-0.15, 0.17], [-0.15, -0.12]),
            ],
        ),
        // Akar: bercak memanjang di bagian akar yang terlihat (dipotong bentuk akar di ToothArt).
        root: ellipse(
            map,
            [PAD + W / 2, yC - Math.min(R * 0.42, 52)],
            (s.neck * 10) / 2 + 6,
            Math.min(R * 0.4, 46),
        ),
        // Kelas 4 = sudut insisal mesial/distal, hanya gigi anterior.
        ...(info.anterior && {
            class_four_mesial: ellipse(
                map,
                crownPt([0.1, 0.9]),
                W * 0.22,
                H * 0.2,
            ),
            class_four_distal: ellipse(
                map,
                crownPt([0.9, 0.9]),
                W * 0.22,
                H * 0.2,
            ),
        }),
    };

    // Garis detail simetris → tanpa cermin X agar path selalu mulai di kiri layar (animasi gambar kiri → kanan).
    const neckHalf = (s.neck * 10) / 2;
    // Garis berhenti 1,5 mm di luar kurva dasar poket agar ujungnya muat di dalam figur.
    const reach = Math.max(neckHalf * 2.1 + DETAIL_LINE_LEAD - width / 2, 0);
    const lineFrame: DetailLineFrame = {
        width,
        height,
        yC,
        neckHalf,
        reach,
        flipY,
        mesialLeft: !mirrorX,
    };
    const gumLine = detailGumPath(lineFrame);
    const scaleLine = ({ y }: { y: number }) => {
        const path = pathBuilder((point) => point);

        path.M([-reach, y]);
        path.L([width + reach, y]);

        return path.toString();
    };

    const [cx1, cy1] = map([0, yC]);
    const [cx2, cy2] = map([0, yC + H * 0.4]);
    const [ax1, ay1] = map([0, yC - R]);
    const [ax2, ay2] = map([0, yC - R * 0.35]);
    const [hx, hy] = map(crownPt([0.34, 0.5]));

    return {
        width,
        height,
        widthMm: width / 10,
        crown: crown.toString(),
        roots,
        details,
        cusps,
        regions,
        lines: {
            gum: pathD(gumLine),
            scale: detailScaleLevels(lineFrame).map(scaleLine),
            frame: lineFrame,
        },
        canals,
        fade: (() => {
            const [fx1, fy1] = map([0, yC - 86]);
            const [fx2, fy2] = map([0, yC - 34]);

            return { x1: fx1, y1: fy1, x2: fx2, y2: fy2 };
        })(),
        hiddenRoot: (frame.rootMax - 86) / 10,
        cervical: { x1: cx1, y1: cy1, x2: cx2, y2: cy2 },
        apex: { x1: ax1, y1: ay1, x2: ax2, y2: ay2 },
        highlight: {
            cx: hx,
            cy: hy,
            rx: W * 0.1,
            ry: H * 0.26,
            rotate: mirrorX ? -8 : 8,
        },
        crownCenter: map(crownPt([0.5, 0.55])),
    };
}

function occlusalOutline(
    kind: Kind,
    jaw: 'upper' | 'lower',
): Seg[] & { start: Pt } {
    const shapes: Record<string, { start: Pt; segs: Seg[] }> = {
        incisor: {
            start: [0.03, 0.32],
            segs: [
                [
                    [0.05, 0.06],
                    [0.95, 0.06],
                    [0.97, 0.32],
                ],
                [
                    [1, 0.52],
                    [0.7, 0.97],
                    [0.5, 0.97],
                ],
                [
                    [0.3, 0.97],
                    [0, 0.52],
                    [0.03, 0.32],
                ],
            ],
        },
        canine: {
            start: [0.45, 0.03],
            segs: [
                [
                    [0.7, 0.06],
                    [0.96, 0.3],
                    [0.98, 0.48],
                ],
                [
                    [0.98, 0.7],
                    [0.7, 0.97],
                    [0.5, 0.97],
                ],
                [
                    [0.3, 0.97],
                    [0.02, 0.72],
                    [0.02, 0.5],
                ],
                [
                    [0.02, 0.3],
                    [0.25, 0.01],
                    [0.45, 0.03],
                ],
            ],
        },
        premolar: {
            start: [0.5, 0.03],
            segs: [
                [
                    [0.85, 0.03],
                    [0.98, 0.2],
                    [0.98, 0.5],
                ],
                [
                    [0.98, 0.8],
                    [0.85, 0.97],
                    [0.5, 0.97],
                ],
                [
                    [0.15, 0.97],
                    [0.02, 0.8],
                    [0.02, 0.5],
                ],
                [
                    [0.02, 0.2],
                    [0.15, 0.03],
                    [0.5, 0.03],
                ],
            ],
        },
        'molar-upper': {
            start: [0.12, 0.07],
            segs: [
                [
                    [0.4, -0.01],
                    [0.75, 0.01],
                    [0.9, 0.09],
                ],
                [
                    [1, 0.16],
                    [1, 0.55],
                    [0.97, 0.75],
                ],
                [
                    [0.94, 0.95],
                    [0.6, 0.99],
                    [0.35, 0.96],
                ],
                [
                    [0.1, 0.93],
                    [0, 0.8],
                    [0.02, 0.45],
                ],
                [
                    [0.03, 0.2],
                    [0.05, 0.11],
                    [0.12, 0.07],
                ],
            ],
        },
        'molar-lower': {
            start: [0.08, 0.1],
            segs: [
                [
                    [0.3, 0.01],
                    [0.7, 0.01],
                    [0.92, 0.1],
                ],
                [
                    [1, 0.2],
                    [1, 0.8],
                    [0.92, 0.9],
                ],
                [
                    [0.7, 0.99],
                    [0.3, 0.99],
                    [0.08, 0.9],
                ],
                [
                    [0, 0.8],
                    [0, 0.2],
                    [0.08, 0.1],
                ],
            ],
        },
    };
    const name =
        kind === 'central' || kind === 'lateral'
            ? 'incisor'
            : kind === 'canine'
              ? 'canine'
              : kind === 'premolar'
                ? 'premolar'
                : `molar-${jaw}`;
    const shape = shapes[name];

    return Object.assign([...shape.segs], { start: shape.start });
}

function occlusalGeometry(
    info: ToothInfo,
    s: Spec,
    width: number,
    height: number,
    mirrorX: boolean,
    flipY: boolean,
): ToothGeometry {
    const W = s.width * 10;
    const D = s.depth * 10;
    const top = (height - D) / 2;
    const map: Map = ([x, y]) => [
        mirrorX ? width - x : x,
        flipY ? height - y : y,
    ];
    const at = ([rx, ry]: Pt): Pt => [PAD + rx * W, top + ry * D];
    const outline = occlusalOutline(s.kind, info.jaw);
    const crown = pathBuilder(map);

    crown.M(at(outline.start));

    for (const [c1, c2, point] of outline) {
        crown.C(at(c1), at(c2), at(point));
    }

    crown.Z();

    const details: ToothGeometry['details'] = [];
    const cusps: ToothGeometry['cusps'] = [];
    const groove = pathBuilder(map);
    const ridge = pathBuilder(map);
    const cusp = (rx: number, ry: number, r: number) => {
        const [cx, cy] = map(at([rx, ry]));

        cusps.push({ cx, cy, r: r * Math.min(W, D) });
    };

    if (s.kind === 'central' || s.kind === 'lateral') {
        ridge.M(at([0.1, 0.3]));
        ridge.C(at([0.35, 0.22]), at([0.65, 0.22]), at([0.9, 0.3]));
        details.push({
            kind: 'fossa',
            d: ellipse(map, at([0.5, 0.58]), W * 0.22, D * 0.16),
        });
        cusp(0.5, 0.82, 0.16);
    } else if (s.kind === 'canine') {
        ridge.M(at([0.45, 0.1]));
        ridge.C(at([0.47, 0.35]), at([0.5, 0.6]), at([0.5, 0.85]));
        cusp(0.47, 0.42, 0.18);
    } else if (s.kind === 'premolar') {
        const y = info.jaw === 'lower' ? 0.58 : 0.5;

        groove.M(at([0.2, y + 0.02]));
        groove.C(
            at([0.38, y - 0.04]),
            at([0.62, y - 0.04]),
            at([0.8, y + 0.02]),
        );
        cusp(0.5, 0.26, 0.2);
        cusp(
            0.5,
            info.jaw === 'lower' ? 0.82 : 0.76,
            info.jaw === 'lower' ? 0.12 : 0.18,
        );
    } else if (info.jaw === 'upper') {
        groove.M(at([0.32, 0.12]));
        groove.C(at([0.36, 0.32]), at([0.48, 0.42]), at([0.46, 0.58]));
        groove.M(at([0.64, 0.08]));
        groove.C(at([0.62, 0.28]), at([0.56, 0.4]), at([0.5, 0.48]));
        groove.M(at([0.46, 0.58]));
        groove.C(at([0.6, 0.68]), at([0.74, 0.72]), at([0.84, 0.88]));
        groove.M(at([0.46, 0.58]));
        groove.C(at([0.36, 0.68]), at([0.26, 0.74]), at([0.14, 0.78]));
        cusp(0.22, 0.28, 0.17);
        cusp(0.72, 0.24, 0.16);
        cusp(0.3, 0.76, 0.19);
        cusp(0.78, 0.74, 0.13);
    } else {
        groove.M(at([0.12, 0.5]));
        groove.C(at([0.35, 0.44]), at([0.65, 0.56]), at([0.88, 0.5]));
        groove.M(at([0.38, 0.47]));
        groove.C(at([0.36, 0.34]), at([0.4, 0.22]), at([0.37, 0.12]));
        groove.M(at([0.68, 0.53]));
        groove.C(at([0.7, 0.38]), at([0.66, 0.24]), at([0.7, 0.14]));
        groove.M(at([0.52, 0.5]));
        groove.C(at([0.55, 0.64]), at([0.5, 0.76]), at([0.53, 0.88]));
        cusp(0.2, 0.26, 0.14);
        cusp(0.55, 0.24, 0.14);
        cusp(0.84, 0.3, 0.11);
        cusp(0.28, 0.74, 0.15);
        cusp(0.74, 0.74, 0.14);
    }

    if (!info.anterior) {
        // Fosa tengah sedikit lebih gelap agar cusp terlihat menonjol.
        details.push({
            kind: 'fossa',
            d: ellipse(map, at([0.5, 0.5]), W * 0.26, D * 0.2),
        });
    }

    details.push({ kind: 'groove', d: groove.toString() });
    details.push({ kind: 'ridge', d: ridge.toString() });

    const anterior = info.anterior;
    const [hx, hy] = map(at([0.36, 0.3]));

    return {
        width,
        height,
        widthMm: width / 10,
        crown: crown.toString(),
        roots: [],
        details: details.filter((detail) => detail.d !== ''),
        cusps,
        regions: {
            buccal: closedShape(
                map,
                at,
                [-0.15, -0.15],
                [
                    line([-0.15, -0.15], [1.15, -0.15]),
                    line([1.15, -0.15], [1.15, 0.24]),
                    [
                        [0.75, 0.33],
                        [0.25, 0.33],
                        [-0.15, 0.24],
                    ],
                    line([-0.15, 0.24], [-0.15, -0.15]),
                ],
            ),
            lingual: closedShape(
                map,
                at,
                [-0.15, 1.15],
                [
                    line([-0.15, 1.15], [1.15, 1.15]),
                    line([1.15, 1.15], [1.15, 0.76]),
                    [
                        [0.75, 0.67],
                        [0.25, 0.67],
                        [-0.15, 0.76],
                    ],
                    line([-0.15, 0.76], [-0.15, 1.15]),
                ],
            ),
            mesial: closedShape(map, at, ...crescentLeft(0.08, 0.92, 0.24)),
            distal: closedShape(
                map,
                at,
                ...mirrorShape(crescentLeft(0.08, 0.92, 0.24)),
            ),
            occlusal: anterior
                ? ellipse(map, at([0.5, 0.47]), W * 0.36, D * 0.13)
                : ellipse(map, at([0.5, 0.5]), W * 0.28, D * 0.19),
        },
        lines: null,
        canals: [],
        fade: null,
        hiddenRoot: 0,
        cervical: null,
        apex: null,
        highlight: {
            cx: hx,
            cy: hy,
            rx: W * 0.16,
            ry: D * 0.1,
            rotate: mirrorX ? 20 : -20,
        },
        crownCenter: map(at([0.5, 0.5])),
    };
}
