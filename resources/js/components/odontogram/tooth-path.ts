import { roundTenth } from '@/components/odontogram/periodontal-path';
import type { Pt } from '@/components/odontogram/periodontal-path';

/** Pemetaan titik kanonik ke koordinat gambar (cermin kuadran dan balik vertikal). */
export type PointMap = (point: Pt) => Pt;

/** Segmen kubik tepi bentuk (relatif: x terhadap lebar, y terhadap tinggi) dari satu titik ke titik berikutnya. */
export type CurveSegment = [Pt, Pt, Pt];

/** Bentuk tertutup relatif: titik awal + segmen kubik. */
export type RelativeShape = [Pt, CurveSegment[]];

/** Penyusun path dengan pemetaan titik (cermin kuadran). */
export function pathBuilder(map: PointMap) {
    const parts: string[] = [];
    const p = (point: Pt) => {
        const [x, y] = map(point);

        return `${roundTenth(x)} ${roundTenth(y)}`;
    };

    return {
        M(point: Pt) {
            parts.push(`M${p(point)}`);
        },
        L(point: Pt) {
            parts.push(`L${p(point)}`);
        },
        Q(control: Pt, point: Pt) {
            parts.push(`Q${p(control)} ${p(point)}`);
        },
        C(control1: Pt, control2: Pt, point: Pt) {
            parts.push(`C${p(control1)} ${p(control2)} ${p(point)}`);
        },
        Z() {
            parts.push('Z');
        },
        toString() {
            return parts.join('');
        },
    };
}

export function ellipse(
    map: PointMap,
    center: Pt,
    rx: number,
    ry: number,
): string {
    const [cx, cy] = map(center);
    const half = `A${roundTenth(rx)} ${roundTenth(ry)} 0 1 0`;

    return `M${roundTenth(cx - rx)} ${roundTenth(cy)}${half} ${roundTenth(cx + rx)} ${roundTenth(cy)}${half} ${roundTenth(cx - rx)} ${roundTenth(cy)}Z`;
}

/** Bentuk tertutup dari titik relatif (dipotong ke mahkota saat digambar; tepi luar boleh keluar mahkota). */
export function closedShape(
    map: PointMap,
    to: PointMap,
    [start, segments]: RelativeShape,
): string {
    const path = pathBuilder(map);

    path.M(to(start));

    for (const [control1, control2, point] of segments) {
        path.C(to(control1), to(control2), to(point));
    }

    path.Z();

    return path.toString();
}

export const line = (a: Pt, b: Pt): CurveSegment => [
    [a[0] + (b[0] - a[0]) / 3, a[1] + (b[1] - a[1]) / 3],
    [a[0] + ((b[0] - a[0]) * 2) / 3, a[1] + ((b[1] - a[1]) * 2) / 3],
    b,
];

/** Bulan sabit di sisi kiri (x relatif 0) setinggi `top`–`bottom`; `depth` = seberapa jauh masuk ke tengah. */
export const crescentLeft = (
    top: number,
    bottom: number,
    depth: number,
): RelativeShape => [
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

export const mirrorShape = ([
    start,
    segments,
]: RelativeShape): RelativeShape => [
    [1 - start[0], start[1]],
    segments.map((segment) =>
        segment.map(([x, y]) => [1 - x, y]),
    ) as CurveSegment[],
];

const BAND_LEFT = -0.15;
const BAND_RIGHT = 1.15;

/**
 * Pita melintang selebar mahkota: sisi lurus dari `top` ke `edge`, tepi bawahnya melengkung ke arah `controlY`.
 * Dipakai daerah servikal (tampak bukal/lingual) dan daerah bukal/lingual tampak oklusal.
 */
export function bandShape(
    top: number,
    edge: number,
    controlY: number,
): RelativeShape {
    return [
        [BAND_LEFT, top],
        [
            line([BAND_LEFT, top], [BAND_RIGHT, top]),
            line([BAND_RIGHT, top], [BAND_RIGHT, edge]),
            [
                [0.75, controlY],
                [0.25, controlY],
                [BAND_LEFT, edge],
            ],
            line([BAND_LEFT, edge], [BAND_LEFT, top]),
        ],
    ];
}
