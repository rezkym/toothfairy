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
    const room = (frame.yC - 14) / 10 - hiddenRoot;

    return Math.max(0, Math.round((peak + 0.5 - room) * 10) / 10);
}
