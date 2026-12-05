/**
 * Penyusun path garis gusi/tulang: path sebagai titik awal + segmen (garis lurus atau kubik) agar bisa
 * dibalik arahnya untuk menyusun pita tertutup di antara dua garis (garis merah → garis biru dibalik).
 */
export type Pt = [number, number];

type Seg = { to: Pt; c1?: Pt; c2?: Pt };

export type LinePath = { start: Pt; segs: Seg[] };

/**
 * Data periodontal satu gigi, urutan [distal, tengah, mesial] per sisi: `buccal`/`lingual` = kedalaman poket
 * (mm), `recession` = resesi (mm, positif = tepi gusi turun ke arah akar).
 */
export type PeriodontalSites = {
    buccal?: number[];
    lingual?: number[];
    recession?: { buccal?: number[]; lingual?: number[] };
};
export type PeriodontalChart = Partial<Record<number, PeriodontalSites>>;

/** Nilai cadangan (mm) saat fungsi pembentuk path memerlukan kedalaman yang tidak disediakan. */
export const NORMAL_DEPTH_MM = 2;

/** Pembulatan ke 0,1 satuan gambar untuk atribut path. */
export const roundTenth = (value: number) => Math.round(value * 10) / 10;
const pt = ([x, y]: Pt) => `${roundTenth(x)} ${roundTenth(y)}`;

function segsD(segs: Seg[]): string[] {
    return segs.map((seg) =>
        seg.c1 && seg.c2
            ? `C${pt(seg.c1)} ${pt(seg.c2)} ${pt(seg.to)}`
            : `L${pt(seg.to)}`,
    );
}

export function pathD(path: LinePath): string {
    return [`M${pt(path.start)}`, ...segsD(path.segs)].join(' ');
}

export function mapPath(path: LinePath, map: (point: Pt) => Pt): LinePath {
    return {
        start: map(path.start),
        segs: path.segs.map((seg) => ({
            to: map(seg.to),
            c1: seg.c1 && map(seg.c1),
            c2: seg.c2 && map(seg.c2),
        })),
    };
}

function endOf(path: LinePath): Pt {
    return path.segs.at(-1)?.to ?? path.start;
}

function reversePath(path: LinePath): LinePath {
    const points = [path.start, ...path.segs.map((seg) => seg.to)];
    const segs: Seg[] = [];

    for (let index = path.segs.length - 1; index >= 0; index--) {
        const seg = path.segs[index];

        segs.push({ to: points[index], c1: seg.c2, c2: seg.c1 });
    }

    return { start: endOf(path), segs };
}

/** Pita tertutup di antara dua garis yang searah (kiri → kanan). */
export function bandD(top: LinePath, bottom: LinePath): string {
    const back = reversePath(bottom);

    return [pathD(top), `L${pt(back.start)}`, ...segsD(back.segs), 'Z'].join(
        ' ',
    );
}

/**
 * Kurva halus melalui titik-titik (Catmull-Rom → kubik), ujung awal/akhir bertangen datar. `straightEnds` = segmen
 * pertama dan terakhir lurus (garis datar di luar gigi pada layar detail).
 */
export function smoothPath(
    points: Pt[],
    straightEnds = false,
    /** Titik dengan tangen datar agar sela gigi tetap datar. */
    flat: ReadonlySet<number> = new Set(),
): LinePath {
    const segs: Seg[] = [];
    const first = straightEnds ? 1 : 0;
    const last = straightEnds ? points.length - 2 : points.length - 1;
    const tangent = (index: number): Pt => {
        if (index <= first || index >= last || flat.has(index)) {
            const next = points[Math.min(index + 1, last)];
            const prev = points[Math.max(index - 1, first)];

            return [(next[0] - prev[0]) / 2, 0];
        }

        const next = points[index + 1];
        const prev = points[index - 1];

        return [(next[0] - prev[0]) / 2, (next[1] - prev[1]) / 2];
    };

    if (straightEnds) {
        segs.push({ to: points[1] });
    }

    for (let index = first; index < last; index++) {
        const a = points[index];
        const b = points[index + 1];
        const ta = tangent(index);
        const tb = tangent(index + 1);

        segs.push({
            c1: [a[0] + ta[0] / 3, a[1] + ta[1] / 3],
            c2: [b[0] - tb[0] / 3, b[1] - tb[1] / 3],
            to: b,
        });
    }

    if (straightEnds) {
        segs.push({ to: points[points.length - 1] });
    }

    return { start: points[0], segs };
}

/**
 * Nilai tiga situs gigi dalam urutan layar kiri → kanan. `mesialLeft` = sisi mesial tampil di kiri layar. Tanpa data →
 * `fallback` (bawaan: kedalaman acuan).
 */
export function screenDepths(
    sites: number[] | undefined,
    mesialLeft: boolean,
    fallback = NORMAL_DEPTH_MM,
): [number, number, number] {
    const [distal, middle, mesial] = [0, 1, 2].map(
        (index) => sites?.[index] ?? fallback,
    );

    return mesialLeft ? [mesial, middle, distal] : [distal, middle, mesial];
}
