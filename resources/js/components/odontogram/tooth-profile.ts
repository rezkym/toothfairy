import { pathD } from '@/components/odontogram/periodontal-path';
import type { Pt } from '@/components/odontogram/periodontal-path';
import { crownEdge } from '@/components/odontogram/tooth-crown-edge';
import {
    detailGumPath,
    detailLineReach,
    detailScaleLevels,
} from '@/components/odontogram/tooth-detail-lines';
import type { DetailLineFrame } from '@/components/odontogram/tooth-detail-lines';
import { PAD } from '@/components/odontogram/tooth-dimensions';
import type {
    FrameLimits,
    ToothSpec,
} from '@/components/odontogram/tooth-dimensions';
import {
    bandShape,
    closedShape,
    crescentLeft,
    ellipse,
    line,
    mirrorShape,
    pathBuilder,
} from '@/components/odontogram/tooth-path';
import type { PointMap } from '@/components/odontogram/tooth-path';
import type { ToothGeometry } from '@/components/odontogram/tooth-anatomy';

/** Tampak lingual sedikit lebih sempit (konvergensi lingual). */
const LINGUAL_SQUEEZE = 0.94;

/** Akar dipudarkan penuh di atas 8,6 mm dari leher dan mulai pudar di 3,4 mm (satuan gambar 0,1 mm). */
const ROOT_FULLY_FADED = 86;
const ROOT_FADE_END = 34;

/** Bercak akar: tengahnya paling jauh 5,2 mm dari leher, jari-jari paling besar 4,6 mm (satuan gambar). */
const ROOT_PATCH_MAX_OFFSET = 52;
const ROOT_PATCH_MAX_RADIUS = 46;

export type ProfileInput = {
    spec: ToothSpec;
    anterior: boolean;
    view: 'buccal' | 'lingual';
    width: number;
    limits: FrameLimits;
    mirrorX: boolean;
    flipY: boolean;
};

/** Ukuran dan pemetaan titik yang dipakai semua bagian gambar tampak bukal/lingual. */
type ProfileContext = {
    spec: ToothSpec;
    lingual: boolean;
    width: number;
    height: number;
    yC: number;
    crownWidth: number;
    crownHeight: number;
    rootLength: number;
    /** Batas leher relatif terhadap lebar mahkota. */
    neckStart: number;
    neckEnd: number;
    mirrorX: boolean;
    flipY: boolean;
    limits: FrameLimits;
    map: PointMap;
    crownPoint: (point: Pt) => Pt;
    toX: (relativeX: number) => number;
    neckX: (position: number) => number;
};

function profileContext(input: ProfileInput): ProfileContext {
    const { spec, view, width, limits, mirrorX, flipY } = input;
    const crownWidth = spec.width * 10;
    const crownHeight = spec.crown * 10;
    const height = PAD * 2 + limits.rootMax + limits.crownMax;
    const yC = PAD + limits.rootMax;
    const lingual = view === 'lingual';
    const squeeze = lingual ? LINGUAL_SQUEEZE : 1;
    const toX = (relativeX: number) =>
        PAD + crownWidth / 2 + (relativeX - 0.5) * crownWidth * squeeze;
    const neckStart = 0.5 - spec.neck / spec.width / 2;
    const neckEnd = 0.5 + spec.neck / spec.width / 2;

    return {
        spec,
        lingual,
        width,
        height,
        yC,
        crownWidth,
        crownHeight,
        rootLength: spec.root * 10,
        neckStart,
        neckEnd,
        mirrorX,
        flipY,
        limits,
        map: ([x, y]) => [mirrorX ? width - x : x, flipY ? height - y : y],
        crownPoint: ([relativeX, relativeY]) => [
            toX(relativeX),
            yC + relativeY * crownHeight,
        ],
        toX,
        neckX: (position) => toX(neckStart + (neckEnd - neckStart) * position),
    };
}

function profileCrown(c: ProfileContext): string {
    const crown = pathBuilder(c.map);
    const start = c.crownPoint([c.neckStart, 0]);
    const edge = crownEdge(
        c.spec.kind,
        c.spec.cusps ?? 2,
        c.neckStart,
        c.neckEnd,
        c.lingual,
    );

    crown.M(start);

    for (const [control1, control2, point] of edge) {
        crown.C(
            c.crownPoint(control1),
            c.crownPoint(control2),
            c.crownPoint(point),
        );
    }

    crown.Q(c.crownPoint([0.5, -0.12]), start);
    crown.Z();

    return crown.toString();
}

function profileRoots(c: ProfileContext): ToothGeometry['roots'] {
    return c.spec.roots.map((root) => {
        const path = pathBuilder(c.map);
        const left = c.neckX(root.from);
        const right = c.neckX(root.to);
        const apexX = c.toX(root.apex);
        const length = c.rootLength * root.length;
        const tip = Math.max(5, (right - left) * 0.12);
        const top = c.yC - length;

        path.M([left, c.yC + 6]);
        path.C(
            [left - 2, c.yC - length * 0.35],
            [apexX - tip * 1.8, c.yC - length * 0.78],
            [apexX - tip, top + tip * 0.6],
        );
        path.Q([apexX, top - tip * 0.6], [apexX + tip, top + tip * 0.6]);
        path.C(
            [apexX + tip * 1.8, c.yC - length * 0.78],
            [right + 2, c.yC - length * 0.35],
            [right, c.yC + 6],
        );
        path.Z();

        return { d: path.toString(), back: root.back === true };
    });
}

/** Kanal akar: dari ruang pulpa (sedikit di sisi mahkota CEJ) ke dekat ujung tiap akar. */
function profileCanals(c: ProfileContext): string[] {
    return c.spec.roots.map((root) => {
        const path = pathBuilder(c.map);
        const neckMid = (c.neckX(root.from) + c.neckX(root.to)) / 2;
        const apexX = c.toX(root.apex);
        const top = c.yC - c.rootLength * root.length;

        path.M([neckMid, c.yC + 14]);
        path.C(
            [neckMid, c.yC - c.rootLength * root.length * 0.35],
            [apexX + (neckMid - apexX) * 0.2, top + c.rootLength * 0.25],
            [apexX, top + 12],
        );

        return path.toString();
    });
}

/** Singulum (tonjolan dekat leher) dan fosa lingual (cekungan) gigi depan. */
function lingualAnteriorDetails(c: ProfileContext): ToothGeometry['details'] {
    const { map, crownPoint, crownWidth: w, crownHeight: h } = c;

    return [
        {
            kind: 'fossa',
            d: ellipse(map, crownPoint([0.5, 0.58]), w * 0.2, h * 0.24),
        },
        {
            kind: 'ridge',
            d: ellipse(map, crownPoint([0.5, 0.2]), w * 0.2, h * 0.12),
        },
    ];
}

/** Alur antarcusp molar tampak bukal. */
function molarGrooveDetail(
    c: ProfileContext,
): ToothGeometry['details'][number] {
    const groove = pathBuilder(c.map);
    const count = c.spec.cusps ?? 2;

    for (let index = 1; index < count; index++) {
        const x = 0.1 + (0.82 / count) * index;

        groove.M(c.crownPoint([x, 0.86]));
        groove.C(
            c.crownPoint([x - 0.01, 0.75]),
            c.crownPoint([x + 0.02, 0.6]),
            c.crownPoint([x, 0.5]),
        );
    }

    return { kind: 'groove', d: groove.toString() };
}

/** Lobus labial samar gigi depan (dua alur vertikal halus). */
function labialLobeDetail(c: ProfileContext): ToothGeometry['details'][number] {
    const lobe = pathBuilder(c.map);

    lobe.M(c.crownPoint([0.36, 0.9]));
    lobe.C(
        c.crownPoint([0.35, 0.7]),
        c.crownPoint([0.37, 0.5]),
        c.crownPoint([0.4, 0.35]),
    );
    lobe.M(c.crownPoint([0.64, 0.9]));
    lobe.C(
        c.crownPoint([0.65, 0.7]),
        c.crownPoint([0.63, 0.5]),
        c.crownPoint([0.6, 0.35]),
    );

    return { kind: 'ridge', d: lobe.toString() };
}

function profileDetails(
    c: ProfileContext,
    anterior: boolean,
): ToothGeometry['details'] {
    const isMolar = c.spec.kind === 'molar' || c.spec.kind === 'primaryMolar';

    if (c.lingual) {
        return anterior ? lingualAnteriorDetails(c) : [];
    }

    return [
        ...(isMolar ? [molarGrooveDetail(c)] : []),
        ...(anterior ? [labialLobeDetail(c)] : []),
    ];
}

/** Pita tepi insisal/oklusal mengikuti lengkung tepi mahkota. */
function incisalBand(c: ProfileContext, anterior: boolean): string {
    const edge = anterior ? 0.8 : 0.76;

    return closedShape(c.map, c.crownPoint, [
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
    ]);
}

/** Bercak memanjang di bagian akar yang terlihat (dipotong bentuk akar di ToothArt). */
function rootRegion(c: ProfileContext): string {
    return ellipse(
        c.map,
        [
            PAD + c.crownWidth / 2,
            c.yC - Math.min(c.rootLength * 0.42, ROOT_PATCH_MAX_OFFSET),
        ],
        (c.spec.neck * 10) / 2 + 6,
        Math.min(c.rootLength * 0.4, ROOT_PATCH_MAX_RADIUS),
    );
}

/** Kelas 4 = sudut insisal mesial/distal, hanya gigi anterior. */
function classFourRegions(c: ProfileContext) {
    const radiusX = c.crownWidth * 0.22;
    const radiusY = c.crownHeight * 0.2;

    return {
        class_four_mesial: ellipse(
            c.map,
            c.crownPoint([0.1, 0.9]),
            radiusX,
            radiusY,
        ),
        class_four_distal: ellipse(
            c.map,
            c.crownPoint([0.9, 0.9]),
            radiusX,
            radiusY,
        ),
    };
}

function profileRegions(
    c: ProfileContext,
    anterior: boolean,
): ToothGeometry['regions'] {
    const mesial = crescentLeft(0.14, 0.96, 0.3);

    return {
        occlusal: incisalBand(c, anterior),
        mesial: closedShape(c.map, c.crownPoint, mesial),
        distal: closedShape(c.map, c.crownPoint, mirrorShape(mesial)),
        // Bercak di tengah mahkota (sepertiga tengah–servikal).
        [c.lingual ? 'lingual' : 'buccal']: ellipse(
            c.map,
            c.crownPoint([0.5, 0.44]),
            c.crownWidth * 0.25,
            c.crownHeight * 0.27,
        ),
        // Pita servikal di dekat leher (CEJ) sisi tampak ini.
        [c.lingual ? 'cervical_lingual' : 'cervical_buccal']: closedShape(
            c.map,
            c.crownPoint,
            bandShape(-0.12, 0.17, 0.25),
        ),
        root: rootRegion(c),
        ...(anterior && classFourRegions(c)),
    };
}

/**
 * Garis detail simetris → tanpa cermin X agar path selalu mulai di kiri layar (animasi gambar kiri → kanan).
 */
function profileDetailLines(
    c: ProfileContext,
): NonNullable<ToothGeometry['lines']> {
    const neckHalf = (c.spec.neck * 10) / 2;
    const reach = detailLineReach(c.width, neckHalf);
    const frame: DetailLineFrame = {
        width: c.width,
        height: c.height,
        yC: c.yC,
        neckHalf,
        reach,
        flipY: c.flipY,
        mesialLeft: !c.mirrorX,
    };
    const scaleLine = ({ y }: { y: number }) => {
        const path = pathBuilder((point) => point);

        path.M([-reach, y]);
        path.L([c.width + reach, y]);

        return path.toString();
    };

    return {
        gum: pathD(detailGumPath(frame)),
        scale: detailScaleLevels(frame).map(scaleLine),
        frame,
    };
}

/** Sumbu gradien vertikal pada kerangka: dari `from` ke `to` (satuan gambar). */
function gradientAxis(c: ProfileContext, from: number, to: number) {
    const [x1, y1] = c.map([0, from]);
    const [x2, y2] = c.map([0, to]);

    return { x1, y1, x2, y2 };
}

function profileShading(
    c: ProfileContext,
): Pick<
    ToothGeometry,
    'fade' | 'hiddenRoot' | 'cervical' | 'apex' | 'highlight' | 'crownCenter'
> {
    const [highlightX, highlightY] = c.map(c.crownPoint([0.34, 0.5]));

    return {
        fade: gradientAxis(c, c.yC - ROOT_FULLY_FADED, c.yC - ROOT_FADE_END),
        hiddenRoot: (c.limits.rootMax - ROOT_FULLY_FADED) / 10,
        cervical: gradientAxis(c, c.yC, c.yC + c.crownHeight * 0.4),
        apex: gradientAxis(c, c.yC - c.rootLength, c.yC - c.rootLength * 0.35),
        highlight: {
            cx: highlightX,
            cy: highlightY,
            rx: c.crownWidth * 0.1,
            ry: c.crownHeight * 0.26,
            rotate: c.mirrorX ? -8 : 8,
        },
        crownCenter: c.map(c.crownPoint([0.5, 0.55])),
    };
}

/** Gambar tampak bukal atau lingual: mahkota, akar, kanal, detail, daerah sentuh, garis gusi, dan bayangan. */
export function profileGeometry(input: ProfileInput): ToothGeometry {
    const c = profileContext(input);

    return {
        width: c.width,
        height: c.height,
        widthMm: c.width / 10,
        crown: profileCrown(c),
        roots: profileRoots(c),
        details: profileDetails(c, input.anterior),
        cusps: [],
        regions: profileRegions(c, input.anterior),
        lines: profileDetailLines(c),
        canals: profileCanals(c),
        ...profileShading(c),
    };
}
