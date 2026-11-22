import {
    ARCH_STACK_GAP_MM,
    archColumns,
} from '@/components/odontogram/arch-layout';
import {
    bandD,
    pathD,
    roundTenth,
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
import type { ToothInfo } from '@/components/odontogram/tooth-anatomy';

/** Skala gigi bawaan (px per mm) bila pemanggil tidak memberi ukuran. */
export const DEFAULT_SCALE_MM = 6;

/** Satuan gambar per mm (gambar grafik memakai 0,1 mm). */
const UNITS_PER_MM = 10;

/**
 * Amplitudo lengkung gusi per kelompok gigi (mm, ke arah akar): gigi depan sempit & lebih tinggi, premolar sedang,
 * molar lebar & landai. Gigi hilang: hampir datar (ridge edentulus melandai).
 */
const SCALLOP_MM = { anterior: 2.6, premolar: 2, molar: 1.4, absent: 0.25 };

/** Gigi susu lebih rendah dari gigi permanen. */
const PRIMARY_SCALLOP_RATIO = 0.75;

/** Posisi gigi permanen terakhir yang masih bergolongan premolar (posisi 4–5). */
const LAST_PREMOLAR_POSITION = 5;

/** Letak tepi mahkota dan bahu leher dari tengah gigi, sebagai bagian dari setengah mahkota / setengah leher. */
const CROWN_EDGE_SHARE = 0.92;
const NECK_SHOULDER_SHARE = 0.7;

/** Bahu garis biru (U lebar) di bagian dari setengah lebar mahkota. */
const BONE_SHOULDER_SHARE = 0.55;

/** Tinggi relatif bahu terhadap puncak gigi pada garis merah. */
const SHOULDER_AMPLITUDE_SHARE = 0.55;

/** Batas atas garis (satuan 0,1 mm dari ujung akar): garis tidak pernah keluar dari tinggi tampak bukal barisnya. */
const APEX_MARGIN = 6;

/** Papila 1 mm di sisi mahkota CEJ (satuan gambar). */
const PAPILLA_OFFSET = 10;

/** Grafik kecil: amplitudo dikecilkan proporsional (skala ≤ 2 mm = minimum, ≥ 5,5 px/mm = penuh). */
const AMPLITUDE_MIN = 0.65;
const AMPLITUDE_BASE_MM = 2;
const AMPLITUDE_SPAN_MM = 3.5;

/** Pembulatan `--odo-line-k` ke seperseribu. */
const LINE_K_PRECISION = 1000;

type AnchorRole = 'edgeLeft' | 'left' | 'peak' | 'right' | 'edgeRight';

type Anchor = { x: number; tooth: number; role: AnchorRole };

/** Indeks situs periodontal (urutan layar kiri → kanan) per peran jangkar. */
const SITE_OF_ROLE = { left: 0, peak: 1, right: 2 };

const isEdge = (role: AnchorRole): role is 'edgeLeft' | 'edgeRight' =>
    role === 'edgeLeft' || role === 'edgeRight';

type ScallopGroup = 'anterior' | 'premolar' | 'molar';

function scallopGroup(info: ToothInfo): ScallopGroup {
    if (info.anterior) {
        return 'anterior';
    }

    return info.position <= LAST_PREMOLAR_POSITION && !info.primary
        ? 'premolar'
        : 'molar';
}

function scallopMm(tooth: number, absent: boolean): number {
    if (absent) {
        return SCALLOP_MM.absent;
    }

    const info = toothInfo(tooth);
    const base = SCALLOP_MM[scallopGroup(info)];

    return info.primary ? base * PRIMARY_SCALLOP_RATIO : base;
}

/**
 * Titik jangkar satu baris: per gigi lima titik — tepi mahkota kiri (datar, setinggi papila), bahu kiri,
 * puncak di leher, bahu kanan, tepi mahkota kanan (datar). Antara tepi kanan satu gigi dan tepi kiri gigi berikutnya garis
 * lurus datar (sela), sehingga bentuknya "puncak kecil di leher, datar di sela", bukan gelombang sinus.
 */
function anchors(quadrants: number[][], gapMm: number): Anchor[] {
    const { columns } = archColumns(quadrants, gapMm);

    return columns.flatMap(({ tooth, x, width }) => {
        const crown = (toothWidthMm(tooth) * UNITS_PER_MM) / 2;
        const neck = (toothNeckMm(tooth) * UNITS_PER_MM) / 2;
        const mid = x + width / 2;

        return [
            { x: mid - crown * CROWN_EDGE_SHARE, tooth, role: 'edgeLeft' },
            { x: mid - neck * NECK_SHOULDER_SHARE, tooth, role: 'left' },
            { x: mid, tooth, role: 'peak' },
            { x: mid + neck * NECK_SHOULDER_SHARE, tooth, role: 'right' },
            { x: mid + crown * CROWN_EDGE_SHARE, tooth, role: 'edgeRight' },
        ] satisfies Anchor[];
    });
}

/** Resesi (mm) tiga situs sisi bukal satu gigi dalam urutan layar; tanpa data = 0. */
function recessions(tooth: number, periodontal: PeriodontalChart | undefined) {
    return screenDepths(
        periodontal?.[tooth]?.recession?.buccal,
        toothInfo(tooth).side === 'left',
        0,
    );
}

/** Garis lurus mendatar dari ujung baris ke tepi gigi pertama/terakhir. */
function withRowEnds(points: Pt[], total: number): Pt[] {
    return [
        [0, points[0][1]],
        ...points,
        [total, points[points.length - 1][1]],
    ];
}

type GumLineInput = {
    points: Anchor[];
    papilla: number;
    absent: Set<number>;
    periodontal: PeriodontalChart | undefined;
    amplitudeScale: number;
    total: number;
};

/** Tinggi (satuan gambar) titik garis merah pada satu jangkar. */
function anchorY(anchor: Anchor, input: GumLineInput): number {
    const { tooth, role } = anchor;

    if (isEdge(role)) {
        return input.papilla;
    }

    const amplitude =
        scallopMm(tooth, input.absent.has(tooth)) *
        UNITS_PER_MM *
        input.amplitudeScale;
    const recession = recessions(tooth, input.periodontal)[SITE_OF_ROLE[role]];
    const share = role === 'peak' ? 1 : SHOULDER_AMPLITUDE_SHARE;

    return Math.max(
        APEX_MARGIN,
        input.papilla - amplitude * share - recession * UNITS_PER_MM,
    );
}

/**
 * Garis merah (batas gusi): datar di sela (setinggi papila), puncak kecil landai di leher tiap gigi (amplitudo per tipe
 * gigi, dikecilkan saat grafik kecil). Resesi tercatat menggeser garis ke arah akar di situs itu.
 */
function gumLine(input: GumLineInput): { path: LinePath; ys: number[] } {
    const { points, total } = input;
    const ys = points.map((anchor) => anchorY(anchor, input));
    const pts = withRowEnds(
        points.map((point, index): Pt => [point.x, ys[index]]),
        total,
    );
    // Titik datar (tepi mahkota) bergeser satu karena titik ujung baris di depan semua jangkar.
    const flat = new Set(
        points.flatMap((point, index) =>
            isEdge(point.role) ? [index + 1] : [],
        ),
    );

    flat.add(0);
    flat.add(pts.length - 1);

    return { path: smoothPath(pts, false, flat), ys };
}

const hasData = (tooth: number, periodontal?: PeriodontalChart) =>
    periodontal?.[tooth]?.buccal !== undefined;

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
        Math.max(APEX_MARGIN, gumY - depth * UNITS_PER_MM);
    const shoulder = crown * BONE_SHOULDER_SHARE;
    const pts: Pt[] = [
        [edgeLeft.x, gumYs[index] - 1],
        [mid - shoulder, y(gumYs[index + 1], depths[0])],
        [mid, y(gumYs[index + 2], depths[1])],
        [mid + shoulder, y(gumYs[index + 3], depths[2])],
        [edgeRight.x, gumYs[index + 4] - 1],
    ];

    return smoothPath(pts, false, new Set([0, 4]));
}

/** Potongan path dari jangkar `from` sampai `to` (segmen smoothPath i = titik i → i+1). */
function slicePath(path: LinePath, from: number, to: number): LinePath {
    const start = from === 0 ? path.start : path.segs[from - 1].to;

    return { start, segs: path.segs.slice(from, to) };
}

/** Skala amplitudo lengkung: grafik kecil dikecilkan proporsional agar tetap landai, tidak runcing. */
const amplitudeScale = (scaleMm: number) =>
    Math.min(
        1,
        Math.max(
            AMPLITUDE_MIN,
            (scaleMm - AMPLITUDE_BASE_MM) / AMPLITUDE_SPAN_MM,
        ),
    );

export type MeasuredTooth = {
    tooth: number;
    /** Letak gigi sepanjang baris (0–1) untuk jeda animasi area biru. */
    at: number;
    gum: string;
    bone: string;
    band: string;
};

export type ArchGumGeometry = {
    width: number;
    height: number;
    /** Jarak gambar dari tepi baris terdekat: tinggi bukal ditambah oklusal dan celah tumpuk (mm). */
    offsetMm: number;
    columns: { tooth: number; x: number; width: number }[];
    gum: string;
    measured: MeasuredTooth[];
    /** Pembulatan skala untuk panjang pola garis (`--odo-line-k`). */
    lineK: number;
};

/** Garis merah utuh per baris dan, untuk tiap gigi berdata, garis merah tegas, garis biru, dan area biru. */
export function archGumGeometry({
    quadrants,
    gapMm,
    scaleMm,
    absent,
    periodontal,
}: {
    quadrants: number[][];
    gapMm: number;
    scaleMm: number;
    absent: number[];
    periodontal: PeriodontalChart | undefined;
}): ArchGumGeometry {
    const teeth = quadrants.flat();
    const frame = toothFrameMm(toothInfo(teeth[0]).primary);
    const { columns, total: width } = archColumns(quadrants, gapMm);
    const points = anchors(quadrants, gapMm);
    const { path, ys } = gumLine({
        points,
        papilla: frame.cervical * UNITS_PER_MM + PAPILLA_OFFSET,
        absent: new Set(absent),
        periodontal,
        amplitudeScale: amplitudeScale(scaleMm),
        total: width,
    });
    // Garis biru, area biru, dan garis merah tegas HANYA di gigi berdata; gigi lain cukup garis merah pudar.
    const measured = teeth
        .filter((tooth) => hasData(tooth, periodontal))
        .map((tooth) => {
            // +1: titik ujung baris di depan semua jangkar.
            const first =
                points.findIndex((point) => point.tooth === tooth) + 1;
            const gumSlice = slicePath(path, first, first + 4);
            const bone = toothBoneLine(points, ys, tooth, periodontal);

            return {
                tooth,
                at: roundTenth(points[first - 1].x / width),
                gum: pathD(gumSlice),
                bone: pathD(bone),
                band: bandD(gumSlice, bone),
            };
        });

    return {
        width,
        height: frame.profile * UNITS_PER_MM,
        offsetMm: frame.occlusal + ARCH_STACK_GAP_MM,
        columns,
        gum: pathD(path),
        measured,
        lineK:
            Math.round((scaleMm / UNITS_PER_MM) * LINE_K_PRECISION) /
            LINE_K_PRECISION,
    };
}
