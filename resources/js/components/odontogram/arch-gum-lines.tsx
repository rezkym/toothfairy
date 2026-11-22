import { useId } from 'react';
import type { CSSProperties } from 'react';

import { MorphPath } from '@/components/odontogram/morph-path';
import {
    bandD,
    pathD,
    screenDepths,
    smoothPath,
} from '@/components/odontogram/periodontal-path';
import type {
    LinePath,
    PeriodontalChart,
    Pt,
} from '@/components/odontogram/periodontal-path';
import {
    toothFrameMm,
    toothInfo,
    toothNeckMm,
    toothWidthMm,
} from '@/components/odontogram/tooth-anatomy';
import { cn } from '@/lib/utils';

/** Lebar kolom gigi grafik (mahkota + bantalan 0,8 mm), mm. */
export const archColumnMm = (tooth: number) => toothWidthMm(tooth) + 0.8;

/** Bantalan tiap sisi garis tengah (mm); sama dengan `pr`/`pl` kuadran di grafik. */
export const ARCH_MIDLINE_PAD_MM = 0.6;

/** Jarak tampak bukal ↔ oklusal dalam satu kolom gigi (mm). */
export const ARCH_STACK_GAP_MM = 0.6;

/** Lebar satu baris rahang (mm) tanpa jarak tambahan: kolom semua gigi + bantalan garis tengah. */
export function archRowWidthMm(quadrants: number[][]): number {
    return (
        quadrants.flat().reduce((sum, tooth) => sum + archColumnMm(tooth), 0) +
        ARCH_MIDLINE_PAD_MM * 2
    );
}

const r1 = (value: number) => Math.round(value * 10) / 10;

/** Posisi kolom gigi dalam satu baris (satuan 0,1 mm): kolom = gigi + bantalan + jarak antargigi `gapMm`. */
function columns(quadrants: number[][], gapMm: number) {
    const result: { tooth: number; x: number; width: number }[] = [];
    let x = 0;

    quadrants.forEach((teeth, side) => {
        if (side > 0) {
            x += ARCH_MIDLINE_PAD_MM * 20;
        }

        for (const tooth of teeth) {
            const width = (archColumnMm(tooth) + gapMm) * 10;

            result.push({ tooth, x, width });
            x += width;
        }
    });

    return { columns: result, total: x };
}

/**
 * Amplitudo lengkung gusi per tipe gigi (mm, ke arah akar): insisivus/kaninus sempit & lebih tinggi, premolar sedang,
 * molar lebar & landai; gigi susu lebih rendah. Gigi hilang: hampir datar (ridge edentulus melandai).
 */
function scallopMm(tooth: number, absent: boolean): number {
    if (absent) {
        return 0.25;
    }

    const info = toothInfo(tooth);
    const base = info.anterior
        ? 2.6
        : info.position <= 5 && !info.primary
          ? 2
          : 1.4;

    return info.primary ? base * 0.75 : base;
}

type Anchor = {
    x: number;
    tooth: number;
    role: 'edgeLeft' | 'left' | 'peak' | 'right' | 'edgeRight';
};

/**
 * Titik jangkar satu baris: per gigi lima titik — tepi mahkota kiri (datar, setinggi papila), bahu kiri,
 * puncak di leher, bahu kanan, tepi mahkota kanan (datar). Antara tepi kanan satu gigi dan tepi kiri gigi berikutnya garis
 * lurus datar (sela), sehingga bentuknya "puncak kecil di leher, datar di sela", bukan gelombang sinus.
 */
function anchors(quadrants: number[][], gapMm: number): Anchor[] {
    const { columns: cols } = columns(quadrants, gapMm);
    const result: Anchor[] = [];

    for (const { tooth, x, width } of cols) {
        const crown = (toothWidthMm(tooth) * 10) / 2;
        const neck = (toothNeckMm(tooth) * 10) / 2;
        const mid = x + width / 2;

        result.push({ x: mid - crown * 0.92, tooth, role: 'edgeLeft' });
        result.push({ x: mid - neck * 0.7, tooth, role: 'left' });
        result.push({ x: mid, tooth, role: 'peak' });
        result.push({ x: mid + neck * 0.7, tooth, role: 'right' });
        result.push({ x: mid + crown * 0.92, tooth, role: 'edgeRight' });
    }

    return result;
}

const isEdge = (role: Anchor['role']) =>
    role === 'edgeLeft' || role === 'edgeRight';

/** Indeks titik datar (tepi mahkota) + ujung baris. */
function flatIndices(points: Anchor[]): Set<number> {
    return new Set(
        points.flatMap((point, index) => (isEdge(point.role) ? [index] : [])),
    );
}

/** Resesi (mm) tiga situs sisi bukal satu gigi dalam urutan layar; tanpa data = 0. */
function recessions(tooth: number, periodontal: PeriodontalChart | undefined) {
    return screenDepths(
        periodontal?.[tooth]?.recession?.buccal,
        toothInfo(tooth).side === 'left',
        0,
    );
}

/** Batas atas garis (satuan 0,1 mm dari ujung akar): garis tidak pernah keluar dari tinggi tampak bukal barisnya. */
const APEX_MARGIN = 6;

const siteOf = (role: Anchor['role']) =>
    role === 'left' ? 0 : role === 'peak' ? 1 : 2;

/** Garis lurus mendatar dari ujung baris ke tepi gigi pertama/terakhir. */
function withRowEnds(points: Pt[], total: number): Pt[] {
    return [
        [0, points[0][1]],
        ...points,
        [total, points[points.length - 1][1]],
    ];
}

/**
 * Garis merah (batas gusi): datar di sela (setinggi papila), puncak kecil landai di leher tiap gigi (amplitudo per tipe
 * gigi, dikecilkan saat grafik kecil). Resesi tercatat menggeser garis ke arah akar di situs itu.
 */
function gumLine(
    points: Anchor[],
    papilla: number,
    absent: Set<number>,
    periodontal: PeriodontalChart | undefined,
    amplitudeScale: number,
    total: number,
): { path: LinePath; ys: number[] } {
    const ys = points.map(({ tooth, role }) => {
        if (isEdge(role)) {
            return papilla;
        }

        const amplitude =
            scallopMm(tooth, absent.has(tooth)) * 10 * amplitudeScale;
        const recession = recessions(tooth, periodontal)[siteOf(role)];

        return Math.max(
            APEX_MARGIN,
            papilla - amplitude * (role === 'peak' ? 1 : 0.55) - recession * 10,
        );
    });
    const pts = withRowEnds(
        points.map((point, index) => [point.x, ys[index]] as Pt),
        total,
    );
    const flat = new Set([...flatIndices(points)].map((index) => index + 1));

    flat.add(0);
    flat.add(pts.length - 1);

    return { path: smoothPath(pts, false, flat), ys };
}

const hasData = (tooth: number | null, periodontal?: PeriodontalChart) =>
    tooth !== null && periodontal?.[tooth]?.buccal !== undefined;

/**
 * Garis biru (dasar poket) SATU gigi berdata. Tepi mahkota bertemu garis
 * merah (area biru tertutup per gigi); bahu di 55% lebar mahkota sedalam situs distal/mesial, tengah sedalam situs tengah,
 * sehingga poket dalam di situs proksimal membentuk lengkung U lebar, bukan paku sempit. Kedalaman + resesi dibatasi tinggi
 * akar yang tampak agar garis tidak menembus baris lain.
 */
function toothBoneLine(
    points: Anchor[],
    gumYs: number[],
    tooth: number,
    periodontal: PeriodontalChart | undefined,
): LinePath {
    const index = points.findIndex((point) => point.tooth === tooth);
    const [edgeLeft, , peak, , edgeRight] = points.slice(index, index + 5);
    const crown = (edgeRight.x - edgeLeft.x) / 2;
    const mid = peak.x;
    const depths = screenDepths(
        periodontal?.[tooth]?.buccal,
        toothInfo(tooth).side === 'left',
        0,
    );
    const y = (gumY: number, depth: number) =>
        Math.max(APEX_MARGIN, gumY - depth * 10);
    const pts: Pt[] = [
        [edgeLeft.x, gumYs[index] - 1],
        [mid - crown * 0.55, y(gumYs[index + 1], depths[0])],
        [mid, y(gumYs[index + 2], depths[1])],
        [mid + crown * 0.55, y(gumYs[index + 3], depths[2])],
        [edgeRight.x, gumYs[index + 4] - 1],
    ];

    return smoothPath(pts, false, new Set([0, 4]));
}

/** Potongan path dari jangkar `from` sampai `to` (segmen smoothPath i = titik i → i+1). */
function slicePath(path: LinePath, from: number, to: number): LinePath {
    const start = from === 0 ? path.start : path.segs[from - 1].to;

    return { start, segs: path.segs.slice(from, to) };
}

/**
 * Garis gusi grafik: satu path merah utuh per rahang yang menyambung melewati semua gigi
 * dan garis tengah, garis biru dengan bentuknya sendiri, dan area biru transparan HANYA di gigi yang punya data
 * periodontal (di antara batas gusi dan dasar poket). Merah tergambar kiri → kanan, biru menyusul, area biru muncul saat
 * garis biru melewatinya (CSS). Angka berubah → garis dan area beranimasi ke bentuk baru (`MorphPath`). `focusTooth`
 * (panel probing): garis gigi itu tegas, sisanya memudar.
 */
export function ArchGumLines({
    quadrants,
    jaw,
    gapMm = 0,
    periodontal,
    absent = [],
    focusTooth = null,
    scaleMm = 6,
    className,
}: {
    /** Skala gigi (px per mm) saat ini; amplitudo lengkung dikecilkan saat grafik kecil. */
    scaleMm?: number;
    quadrants: number[][];
    jaw: 'upper' | 'lower';
    /** Jarak tambahan per gigi (mm) agar baris membentang selebar kartu. */
    gapMm?: number;
    periodontal?: PeriodontalChart;
    /** Gigi hilang/dicabut: garis gusi di atasnya melandai (hampir datar). */
    absent?: number[];
    /** Gigi aktif panel probing; null = semua sama tegas. */
    focusTooth?: number | null;
    className?: string;
}) {
    const id = useId().replace(/[^a-zA-Z0-9]/g, '');
    const teeth = quadrants.flat();

    if (teeth.length === 0) {
        return null;
    }

    const frame = toothFrameMm(toothInfo(teeth[0]).primary);
    const { columns: cols, total: width } = columns(quadrants, gapMm);
    const height = frame.profile * 10;
    const cervical = frame.cervical * 10;
    // Papila 1 mm di sisi mahkota CEJ; puncak lengkung ke arah akar sesuai tipe gigi.
    const papilla = cervical + 10;
    const points = anchors(quadrants, gapMm);
    // Grafik kecil (skala < ±5,5 px/mm): amplitudo dikecilkan proporsional agar tetap landai, tidak runcing.
    const amplitudeScale = Math.min(1, Math.max(0.65, (scaleMm - 2) / 3.5));
    const { path: gum, ys: gumYs } = gumLine(
        points,
        papilla,
        new Set(absent),
        periodontal,
        amplitudeScale,
        width,
    );
    const offset = `calc(var(--odo-mm) * ${frame.occlusal + ARCH_STACK_GAP_MM})`;
    // garis biru, area biru, dan garis merah tegas HANYA di gigi berdata; gigi lain cukup garis merah pudar
    // (batas gusi normal di leher gigi), tanpa garis acuan.
    const measured = teeth
        .filter((tooth) => hasData(tooth, periodontal))
        .map((tooth) => {
            // +1: titik ujung baris di depan semua jangkar.
            const first =
                points.findIndex((point) => point.tooth === tooth) + 1;
            const gumSlice = slicePath(gum, first, first + 4);
            const bone = toothBoneLine(points, gumYs, tooth, periodontal);

            return {
                tooth,
                at: r1(points[first - 1].x / width),
                gum: pathD(gumSlice),
                bone: pathD(bone),
                band: bandD(gumSlice, bone),
            };
        });
    const focus = cols.find((column) => column.tooth === focusTooth);
    const lines = (tagged: boolean, only: number | null = null) => (
        <>
            {/* Garis merah utuh pudar: batas gusi normal (belum diukur). */}
            <MorphPath
                d={pathD(gum)}
                pathLength={1}
                className="odo-line odo-line-gum odo-line-reference"
                data-line={tagged ? 'gum' : undefined}
            />
            {measured
                .filter((item) => only === null || item.tooth === only)
                .map((item) => (
                    <g
                        key={item.tooth}
                        style={
                            {
                                '--odo-band-at': item.at,
                            } as CSSProperties
                        }
                    >
                        <MorphPath
                            d={item.band}
                            filter={`url(#${id}-soft)`}
                            className="odo-band"
                            data-line={tagged ? 'band' : undefined}
                            data-tooth={tagged ? item.tooth : undefined}
                        />
                        <MorphPath
                            d={item.bone}
                            pathLength={1}
                            className="odo-line odo-line-bone odo-line-measured"
                            data-line={tagged ? 'bone' : undefined}
                            data-tooth={tagged ? item.tooth : undefined}
                        />
                        <MorphPath
                            d={item.gum}
                            pathLength={1}
                            className="odo-line odo-line-gum odo-line-measured"
                            data-line={tagged ? 'gum-measured' : undefined}
                            data-tooth={tagged ? item.tooth : undefined}
                        />
                    </g>
                ))}
        </>
    );

    return (
        <svg
            aria-hidden="true"
            focusable="false"
            data-test={`odontogram-gum-${jaw}`}
            data-focus={focus === undefined ? undefined : focusTooth}
            viewBox={`0 0 ${r1(width)} ${r1(height)}`}
            preserveAspectRatio="none"
            className={cn(
                'odo-gum-lines pointer-events-none absolute left-1/2 z-[1] -translate-x-1/2 overflow-visible',
                className,
            )}
            style={
                {
                    // 1 satuan gambar = scaleMm/10 px; panjang pola garis = k agar gambar kiri → kanan
                    // memakai seluruh durasi animasi dan berakhir utuh (odontogram.css `.odo-gum-lines .odo-line`).
                    ...({
                        '--odo-line-k': String(
                            Math.round((scaleMm / 10) * 1000) / 1000,
                        ),
                    } as CSSProperties),
                    width: `calc(var(--odo-mm) * ${r1(width / 10)})`,
                    height: `calc(var(--odo-mm) * ${r1(height / 10)})`,
                    ...(jaw === 'upper' ? { bottom: offset } : { top: offset }),
                } as CSSProperties
            }
        >
            <g
                transform={
                    jaw === 'lower'
                        ? `matrix(1 0 0 -1 0 ${r1(height)})`
                        : undefined
                }
            >
                <defs>
                    {/* Tepi area biru lembut. */}
                    <filter
                        id={`${id}-soft`}
                        x="-10%"
                        y="-50%"
                        width="120%"
                        height="200%"
                    >
                        <feGaussianBlur stdDeviation="1.2" />
                    </filter>
                    {focus !== undefined && (
                        <clipPath id={`${id}-focus`}>
                            <rect
                                x={focus.x}
                                y={-height}
                                width={focus.width}
                                height={height * 3}
                            />
                        </clipPath>
                    )}
                </defs>
                <g
                    className={cn(
                        'odo-lines-layer',
                        // Semua baris memudar selama panel probing terbuka, termasuk rahang tanpa gigi aktif.
                        focusTooth !== null && 'odo-lines-dim',
                    )}
                >
                    {lines(true)}
                </g>
                {focus !== undefined && (
                    <g
                        clipPath={`url(#${id}-focus)`}
                        className="odo-lines-focus"
                    >
                        {lines(false, focusTooth)}
                    </g>
                )}
            </g>
        </svg>
    );
}
