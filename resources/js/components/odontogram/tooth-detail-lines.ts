import {
    mapPath,
    roundTenth,
    screenDepths,
    smoothPath,
} from '@/components/odontogram/periodontal-path';
import type { LinePath, Pt } from '@/components/odontogram/periodontal-path';

/** Kerangka garis layar detail (satuan 0,1 mm, koordinat kanonik sebelum dibalik vertikal). */
export type DetailLineFrame = {
    width: number;
    height: number;
    yC: number;
    neckHalf: number;
    reach: number;
    flipY: boolean;
    mesialLeft: boolean;
};

/**
 * Jarak antargaris skala putus-putus layar detail (mm). Bilangan bulat agar angka di samping garis mudah
 * dibaca; 2 mm karena 1 mm terlalu rapat (±10,5 px di 1288×800 dan 7 px di ponsel; batas nyaman ±10 px + angka 12 px).
 */
export const DETAIL_SCALE_STEP_MM = 2;

/** Jumlah garis skala: 2, 4, 6, 8, 10 mm. */
const DETAIL_SCALE_COUNT = 5;

/** Satuan gambar per mm (gambar memakai 0,1 mm). */
const UNITS_PER_MM = 10;

/** Panjang garis datar di luar ujung kurva layar detail (satuan gambar). */
const DETAIL_LINE_LEAD = 15;

/** Lebar kurva dasar poket dan garis gusi dibanding setengah leher gigi. */
const POCKET_FLARE = 2.1;

/** Garis gusi datar berada 0,8 mm di sisi mahkota dari garis leher (CEJ). */
const GUM_FLAT_OFFSET = 8;

/** Lekuk terdalam garis gusi tanpa resesi: 1,4 mm ke arah akar dari garis leher (CEJ). */
const GUM_DIP_OFFSET = 14;

/** Jarak minimal antarangka kedalaman (satuan gambar), 2,2 mm, untuk gigi berleher sempit. */
const MIN_LABEL_SPACING = 22;

/** Posisi y garis gusi datar di luar gigi. */
const gumFlatY = (frame: Pick<DetailLineFrame, 'yC'>) =>
    frame.yC + GUM_FLAT_OFFSET;

/** Posisi y lekuk garis gusi: titik tempat kedalaman poket dan skala mm diukur. */
const gumDipY = (frame: Pick<DetailLineFrame, 'yC'>) =>
    frame.yC - GUM_DIP_OFFSET;

/** Garis berhenti 1,5 mm di luar kurva dasar poket agar ujungnya muat di dalam figur. */
export const detailLineReach = (width: number, neckHalf: number): number =>
    Math.max(neckHalf * POCKET_FLARE + DETAIL_LINE_LEAD - width / 2, 0);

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
    const { width, neckHalf, reach } = frame;
    const flat = gumFlatY(frame);
    const dip = gumDipY(frame);
    const mid = width / 2;
    const half = (flat + dip) / 2;
    const [left, middle, right] = screenDepths(
        recession,
        frame.mesialLeft,
        0,
    ).map((value) => value * UNITS_PER_MM);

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
    const { width, neckHalf, reach } = frame;
    const flat = gumFlatY(frame);
    const dip = gumDipY(frame);
    const mid = width / 2;
    const [left, middle, right] = screenDepths(sites, frame.mesialLeft);
    const [recLeft, recMiddle, recRight] = screenDepths(
        recession,
        frame.mesialLeft,
        0,
    );
    const deep = (depth: number, rec: number) =>
        dip - (depth + rec) * UNITS_PER_MM;

    // Bentuk U melandai dari garis gusi untuk memperlihatkan dasar poket yang lebar.
    return mapPath(
        smoothPath(
            [
                [-reach, flat],
                [mid - neckHalf * POCKET_FLARE, flat],
                [mid - neckHalf * 1.35, (flat + deep(left, recLeft)) / 2 + 4],
                [mid - neckHalf * 0.6, deep(left * 0.88, recLeft)],
                [mid, deep(middle, recMiddle)],
                [mid + neckHalf * 0.6, deep(right * 0.88, recRight)],
                [mid + neckHalf * 1.35, (flat + deep(right, recRight)) / 2 + 4],
                [mid + neckHalf * POCKET_FLARE, flat],
                [width + reach, flat],
            ],
            true,
        ),
        flipFor(frame),
    );
}

/**
 * Letak angka kedalaman poket tiga situs (urutan layar kiri → kanan) — di tengah area biru pada tiap situs
 * (antara garis merah dan garis biru), sehingga angka selalu berada di area yang tampak.
 */
export function detailDepthLabelPoints(
    frame: DetailLineFrame,
    sites: number[],
    recession?: number[],
): Pt[] {
    const { width, neckHalf } = frame;
    const dip = gumDipY(frame);
    const depths = screenDepths(sites, frame.mesialLeft);
    const recessions = screenDepths(recession, frame.mesialLeft, 0);
    const spacing = Math.max(neckHalf * 0.6, MIN_LABEL_SPACING);

    return [-1, 0, 1].map((side, index) =>
        flipFor(frame)([
            width / 2 + side * spacing,
            dip - (recessions[index] + depths[index] / 2) * UNITS_PER_MM,
        ]),
    );
}

/**
 * Tingkat garis skala layar detail — `mm` dihitung dari leher gigi (titik terdalam lekuk garis merah tanpa
 * resesi, tempat garis biru diukur) ke arah akar, sehingga dasar poket di tengah terbaca langsung pada skala bila resesi 0.
 * `y` dalam satuan gambar (sudah dibalik untuk tampak lingual).
 */
export function detailScaleLevels(
    frame: Pick<DetailLineFrame, 'yC' | 'height' | 'flipY'>,
): { mm: number; y: number }[] {
    const neck = gumDipY(frame);

    return Array.from({ length: DETAIL_SCALE_COUNT }, (_, index) => {
        const mm = (index + 1) * DETAIL_SCALE_STEP_MM;
        const y = neck - mm * UNITS_PER_MM;

        return { mm, y: frame.flipY ? frame.height - y : y };
    });
}

/**
 * Berapa mm puncak garis biru/merah (kedalaman + resesi terdalam dari leher gigi) melewati bagian gambar yang tampak
 * di arah akar — akar gambar detail ditarik masuk `hiddenRoot` mm (margin negatif), jadi poket dalam bisa keluar dari
 * figur. 0 = muat. Dipakai layar detail ponsel untuk menambah ruang agar kurva utuh (gigi tidak dikecilkan).
 */
export function detailLineOvershootMm(
    frame: Pick<DetailLineFrame, 'yC'>,
    hiddenRoot: number,
    sites: number[] | undefined,
    recession: number[] | undefined,
): number {
    if (sites === undefined) {
        return 0;
    }

    const peak = Math.max(
        ...sites.map(
            (depth, index) => depth + Math.max(recession?.[index] ?? 0, 0),
        ),
    );
    const room = gumDipY(frame) / UNITS_PER_MM - hiddenRoot;

    return Math.max(0, roundTenth(peak + 0.5 - room));
}
