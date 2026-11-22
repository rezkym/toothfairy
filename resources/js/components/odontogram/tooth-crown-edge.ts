import type { CurveSegment } from '@/components/odontogram/tooth-path';
import type { ToothKind } from '@/components/odontogram/tooth-dimensions';

/** Letak awal dan akhir deretan cusp molar pada tepi mahkota (relatif terhadap lebar mahkota). */
const MOLAR_CUSP_START = 0.1;
const MOLAR_CUSP_END = 0.92;

function incisorEdge(a: number, b: number, round: number): CurveSegment[] {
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

function canineEdge(a: number, b: number): CurveSegment[] {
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

/** `tip` = tinggi relatif ujung cusp (lebih rendah pada tampak lingual). */
function premolarEdge(a: number, b: number, tip: number): CurveSegment[] {
    return [
        [
            [a - 0.03, 0.15],
            [-0.02, 0.35],
            [0, 0.55],
        ],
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
        [
            [1.02, 0.35],
            [b + 0.04, 0.15],
            [b, 0],
        ],
    ];
}

/** Dua segmen satu cusp molar; cusp terakhir menyambung ke sisi distal. */
function molarCuspEdge(
    index: number,
    count: number,
    lingual: boolean,
): CurveSegment[] {
    const step = (MOLAR_CUSP_END - MOLAR_CUSP_START) / count;
    const left = MOLAR_CUSP_START + step * index;
    const tip = left + step / 2;
    const right = left + step;
    const isLast = index === count - 1;
    const height = lingual && isLast ? 0.9 : 0.99;
    const rise: CurveSegment = [
        [left + step * 0.12, index === 0 ? 0.95 : 0.94],
        [tip - step * 0.3, height],
        [tip, height],
    ];
    const fall: CurveSegment = isLast
        ? [
              [tip + step * 0.25, height],
              [right - step * 0.05, 0.92],
              [0.96, 0.8],
          ]
        : [
              [tip + step * 0.3, height],
              [right - step * 0.12, 0.94],
              [right, 0.935],
          ];

    return [rise, fall];
}

/** `count` = jumlah cusp yang terlihat (tampak lingual molar selalu dua). */
function molarEdge(
    a: number,
    b: number,
    count: number,
    lingual: boolean,
): CurveSegment[] {
    const cusps = Array.from({ length: count }, (_, index) =>
        molarCuspEdge(index, count, lingual),
    ).flat();

    return [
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
        ...cusps,
        [
            [1, 0.7],
            [1.01, 0.6],
            [1, 0.48],
        ],
        [
            [0.99, 0.3],
            [b + 0.04, 0.12],
            [b, 0],
        ],
    ];
}

/** Molar susu dengan kurang dari tiga cusp tampak lingual memakai tepi premolar. */
const isPremolarShaped = (kind: ToothKind, cusps: number, lingual: boolean) =>
    kind === 'premolar' || (lingual && cusps < 3 && kind !== 'molar');

/** Tepi mahkota tampak bukal/lingual (relatif, mesial → distal). `a`/`b` = batas leher relatif terhadap lebar. */
export function crownEdge(
    kind: ToothKind,
    cusps: number,
    a: number,
    b: number,
    lingual: boolean,
): CurveSegment[] {
    if (kind === 'central' || kind === 'lateral') {
        return incisorEdge(a, b, kind === 'lateral' ? 0.1 : 0.04);
    }

    if (kind === 'canine') {
        return canineEdge(a, b);
    }

    if (isPremolarShaped(kind, cusps, lingual)) {
        return premolarEdge(a, b, lingual ? 0.92 : 1);
    }

    return molarEdge(a, b, lingual ? 2 : cusps, lingual);
}
