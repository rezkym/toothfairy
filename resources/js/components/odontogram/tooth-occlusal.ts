import type { Pt } from '@/components/odontogram/periodontal-path';
import {
    bandShape,
    closedShape,
    crescentLeft,
    ellipse,
    mirrorShape,
    pathBuilder,
} from '@/components/odontogram/tooth-path';
import type {
    CurveSegment,
    PointMap,
} from '@/components/odontogram/tooth-path';
import { PAD } from '@/components/odontogram/tooth-dimensions';
import type {
    Jaw,
    ToothKind,
    ToothSpec,
} from '@/components/odontogram/tooth-dimensions';
import type { ToothGeometry } from '@/components/odontogram/tooth-anatomy';

/** Titik awal dan segmen kubik tepi oklusal (relatif terhadap lebar dan kedalaman mahkota). */
type OcclusalOutline = { start: Pt; segs: CurveSegment[] };

type OutlineName =
    | 'incisor'
    | 'canine'
    | 'premolar'
    | 'molarUpper'
    | 'molarLower';

const OCCLUSAL_OUTLINES: Record<OutlineName, OcclusalOutline> = {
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
    molarUpper: {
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
    molarLower: {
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

function outlineName(kind: ToothKind, jaw: Jaw): OutlineName {
    if (kind === 'central' || kind === 'lateral') {
        return 'incisor';
    }

    if (kind === 'canine' || kind === 'premolar') {
        return kind;
    }

    return jaw === 'upper' ? 'molarUpper' : 'molarLower';
}

/** Kurva kubik: titik awal, dua titik kontrol, titik akhir (relatif). */
type CubicCurve = [Pt, Pt, Pt, Pt];

/** Cusp: letak x, letak y, dan jari-jari relatif terhadap sisi terpendek mahkota. */
type OcclusalCusp = [number, number, number];

/** Cekungan (fosa): pusat relatif, jari-jari relatif terhadap lebar dan kedalaman mahkota. */
type Fossa = { center: Pt; rx: number; ry: number };

type OcclusalAnatomy = {
    fossa: Fossa | null;
    grooves: CubicCurve[];
    ridges: CubicCurve[];
    cusps: OcclusalCusp[];
};

/** Fosa tengah premolar dan molar sedikit lebih gelap agar cusp terlihat menonjol. */
const CENTRAL_FOSSA: Fossa = { center: [0.5, 0.5], rx: 0.26, ry: 0.2 };

const INCISOR_ANATOMY: OcclusalAnatomy = {
    fossa: { center: [0.5, 0.58], rx: 0.22, ry: 0.16 },
    grooves: [],
    ridges: [
        [
            [0.1, 0.3],
            [0.35, 0.22],
            [0.65, 0.22],
            [0.9, 0.3],
        ],
    ],
    cusps: [[0.5, 0.82, 0.16]],
};

const CANINE_ANATOMY: OcclusalAnatomy = {
    fossa: null,
    grooves: [],
    ridges: [
        [
            [0.45, 0.1],
            [0.47, 0.35],
            [0.5, 0.6],
            [0.5, 0.85],
        ],
    ],
    cusps: [[0.47, 0.42, 0.18]],
};

const UPPER_MOLAR_ANATOMY: OcclusalAnatomy = {
    fossa: CENTRAL_FOSSA,
    grooves: [
        [
            [0.32, 0.12],
            [0.36, 0.32],
            [0.48, 0.42],
            [0.46, 0.58],
        ],
        [
            [0.64, 0.08],
            [0.62, 0.28],
            [0.56, 0.4],
            [0.5, 0.48],
        ],
        [
            [0.46, 0.58],
            [0.6, 0.68],
            [0.74, 0.72],
            [0.84, 0.88],
        ],
        [
            [0.46, 0.58],
            [0.36, 0.68],
            [0.26, 0.74],
            [0.14, 0.78],
        ],
    ],
    ridges: [],
    cusps: [
        [0.22, 0.28, 0.17],
        [0.72, 0.24, 0.16],
        [0.3, 0.76, 0.19],
        [0.78, 0.74, 0.13],
    ],
};

const LOWER_MOLAR_ANATOMY: OcclusalAnatomy = {
    fossa: CENTRAL_FOSSA,
    grooves: [
        [
            [0.12, 0.5],
            [0.35, 0.44],
            [0.65, 0.56],
            [0.88, 0.5],
        ],
        [
            [0.38, 0.47],
            [0.36, 0.34],
            [0.4, 0.22],
            [0.37, 0.12],
        ],
        [
            [0.68, 0.53],
            [0.7, 0.38],
            [0.66, 0.24],
            [0.7, 0.14],
        ],
        [
            [0.52, 0.5],
            [0.55, 0.64],
            [0.5, 0.76],
            [0.53, 0.88],
        ],
    ],
    ridges: [],
    cusps: [
        [0.2, 0.26, 0.14],
        [0.55, 0.24, 0.14],
        [0.84, 0.3, 0.11],
        [0.28, 0.74, 0.15],
        [0.74, 0.74, 0.14],
    ],
};

/** Alur tengah premolar melengkung: bawah di y 0,58, atas di y 0,5 (relatif). */
function premolarAnatomy(jaw: Jaw): OcclusalAnatomy {
    const lower = jaw === 'lower';
    const y = lower ? 0.58 : 0.5;

    return {
        fossa: CENTRAL_FOSSA,
        grooves: [
            [
                [0.2, y + 0.02],
                [0.38, y - 0.04],
                [0.62, y - 0.04],
                [0.8, y + 0.02],
            ],
        ],
        ridges: [],
        cusps: [
            [0.5, 0.26, 0.2],
            [0.5, lower ? 0.82 : 0.76, lower ? 0.12 : 0.18],
        ],
    };
}

function occlusalAnatomy(kind: ToothKind, jaw: Jaw): OcclusalAnatomy {
    if (kind === 'central' || kind === 'lateral') {
        return INCISOR_ANATOMY;
    }

    if (kind === 'canine') {
        return CANINE_ANATOMY;
    }

    if (kind === 'premolar') {
        return premolarAnatomy(jaw);
    }

    return jaw === 'upper' ? UPPER_MOLAR_ANATOMY : LOWER_MOLAR_ANATOMY;
}

/** Titik relatif (lebar × kedalaman mahkota) ke koordinat kanonik gambar. */
type AtPoint = (point: Pt) => Pt;

function curvesPath(map: PointMap, at: AtPoint, curves: CubicCurve[]): string {
    const path = pathBuilder(map);

    for (const [start, control1, control2, end] of curves) {
        path.M(at(start));
        path.C(at(control1), at(control2), at(end));
    }

    return path.toString();
}

type OcclusalCrown = Pick<ToothGeometry, 'crown' | 'details' | 'cusps'>;

type OcclusalFrame = {
    kind: ToothKind;
    jaw: Jaw;
    map: PointMap;
    at: AtPoint;
    crownWidth: number;
    crownDepth: number;
};

/** Mahkota tampak oklusal: bentuk tepi, fosa, alur, rigi, dan cusp. */
function occlusalCrown(frame: OcclusalFrame): OcclusalCrown {
    const { kind, jaw, map, at, crownWidth, crownDepth } = frame;
    const { start, segs } = OCCLUSAL_OUTLINES[outlineName(kind, jaw)];
    const { fossa, grooves, ridges, cusps } = occlusalAnatomy(kind, jaw);
    const crown = pathBuilder(map);

    crown.M(at(start));

    for (const [control1, control2, point] of segs) {
        crown.C(at(control1), at(control2), at(point));
    }

    crown.Z();

    const details: OcclusalCrown['details'] = [
        ...(fossa === null
            ? []
            : [
                  {
                      kind: 'fossa' as const,
                      d: ellipse(
                          map,
                          at(fossa.center),
                          crownWidth * fossa.rx,
                          crownDepth * fossa.ry,
                      ),
                  },
              ]),
        { kind: 'groove', d: curvesPath(map, at, grooves) },
        { kind: 'ridge', d: curvesPath(map, at, ridges) },
    ];

    return {
        crown: crown.toString(),
        details: details.filter((detail) => detail.d !== ''),
        cusps: cusps.map(([x, y, radius]) => {
            const [cx, cy] = map(at([x, y]));

            return { cx, cy, r: radius * Math.min(crownWidth, crownDepth) };
        }),
    };
}

/** Daerah sentuh permukaan pada gambar oklusal. */
function occlusalRegions(
    frame: OcclusalFrame,
    anterior: boolean,
): ToothGeometry['regions'] {
    const { map, at, crownWidth, crownDepth } = frame;
    const side = crescentLeft(0.08, 0.92, 0.24);

    return {
        buccal: closedShape(map, at, bandShape(-0.15, 0.24, 0.33)),
        lingual: closedShape(map, at, bandShape(1.15, 0.76, 0.67)),
        mesial: closedShape(map, at, side),
        distal: closedShape(map, at, mirrorShape(side)),
        occlusal: anterior
            ? ellipse(
                  map,
                  at([0.5, 0.47]),
                  crownWidth * 0.36,
                  crownDepth * 0.13,
              )
            : ellipse(
                  map,
                  at([0.5, 0.5]),
                  crownWidth * 0.28,
                  crownDepth * 0.19,
              ),
    };
}

export type OcclusalInput = {
    spec: ToothSpec;
    jaw: Jaw;
    anterior: boolean;
    width: number;
    height: number;
    mirrorX: boolean;
    flipY: boolean;
};

/** Gambar tampak oklusal (bukal di atas, mesial di kiri): mahkota, daerah sentuh, dan kilau. */
export function occlusalGeometry(input: OcclusalInput): ToothGeometry {
    const { spec, jaw, anterior, width, height, mirrorX, flipY } = input;
    const crownWidth = spec.width * 10;
    const crownDepth = spec.depth * 10;
    const top = (height - crownDepth) / 2;
    const map: PointMap = ([x, y]) => [
        mirrorX ? width - x : x,
        flipY ? height - y : y,
    ];
    const at: AtPoint = ([rx, ry]) => [
        PAD + rx * crownWidth,
        top + ry * crownDepth,
    ];
    const frame: OcclusalFrame = {
        kind: spec.kind,
        jaw,
        map,
        at,
        crownWidth,
        crownDepth,
    };
    const [highlightX, highlightY] = map(at([0.36, 0.3]));

    return {
        width,
        height,
        widthMm: width / 10,
        ...occlusalCrown(frame),
        roots: [],
        regions: occlusalRegions(frame, anterior),
        lines: null,
        canals: [],
        fade: null,
        hiddenRoot: 0,
        cervical: null,
        apex: null,
        highlight: {
            cx: highlightX,
            cy: highlightY,
            rx: crownWidth * 0.16,
            ry: crownDepth * 0.1,
            rotate: mirrorX ? 20 : -20,
        },
        crownCenter: map(at([0.5, 0.5])),
    };
}
