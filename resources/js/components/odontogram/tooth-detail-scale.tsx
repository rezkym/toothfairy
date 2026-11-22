import { useLayoutEffect, useRef, useState } from 'react';

import { detailScaleLevels } from '@/components/odontogram/tooth-detail-lines';
import type { DetailLineFrame } from '@/components/odontogram/tooth-detail-lines';

/** Ukuran angka di layar (px), tetap sama di semua ukuran gigi; label sekunder ≥ 12 px. */
const LABEL_PX = 12;

/** Halo warna kartu di sekeliling angka (px) agar garis di bawahnya tidak mengganggu. */
const HALO_PX = 3;

/**
 * Angka menempel di tepi kiri daerah gambar yang terlihat (px): tidak ada potongan garis di kiri angka yang bisa terbaca
 * sebagai tanda minus ("-2").
 */
const EDGE_PX = 0;

/** Perkiraan sebelum diukur (mis. render pertama/test): 1 satuan gambar = 1 px, angka tepat di kiri gigi. */
const UNMEASURED = { unit: 1, left: -22, hidden: [] as number[] };

/** Meja kerja layar detail (markup panel): memotong isi di luar tingginya. */
const WORKBENCH_SELECTOR = '.odo-workbench';

/** Tinggi angka (huruf kapital) kira-kira 3/4 ukuran fontnya. */
const LABEL_HEIGHT_RATIO = 0.75;

type Fit = { unit: number; left: number; hidden: number[] };

/**
 * Garis yang angkanya tidak ditulis: pusat angka di luar daerah yang tampak di meja kerja, atau sebaris dengan
 * keterangan tampak ("Lingual") di ponsel.
 */
function hiddenLevels(
    levelYs: number[],
    unit: number,
    top: number,
    clip: DOMRect | undefined,
    caption: DOMRect | undefined,
): number[] {
    if (clip === undefined) {
        return [];
    }

    const half = (LABEL_PX * LABEL_HEIGHT_RATIO) / 2;

    return levelYs.filter((y) => {
        const center = top + y * unit;
        const outsideWorkbench =
            center - half < clip.top || center + half > clip.bottom;
        const onCaption =
            caption !== undefined &&
            center + half > caption.top &&
            center - half < caption.bottom;

        return outsideWorkbench || onCaption;
    });
}

/** Skala gambar, tepi kiri angka, dan garis yang disembunyikan; `null` bila svg belum punya lebar. */
function measureFit(
    svg: SVGSVGElement,
    box: HTMLElement,
    {
        width,
        reach,
        levelYs,
    }: { width: number; reach: number; levelYs: number[] },
): Fit | null {
    // Lebar tata letak (tanpa transformasi miring saat penunjuk bergerak).
    const unit = svg.clientWidth / width;

    if (unit <= 0) {
        return null;
    }

    // Skala gambar untuk panjang pola garis merah/biru (odontogram.css `--odo-line-k`), agar garis tergambar utuh.
    svg.style.setProperty('--odo-line-k', String(unit));
    // Figur memotong garis hanya bila `overflow-x` bukan visible (ponsel, tahap memilih permukaan);
    // pada tampilan awal desktop garis utuh terlihat, jadi angka berada di awal garis.
    const visible =
        getComputedStyle(box).overflowX === 'visible'
            ? Infinity
            : box.clientWidth / unit;
    const clip = svg.closest(WORKBENCH_SELECTOR)?.getBoundingClientRect();
    const caption = box.querySelector('figcaption')?.getBoundingClientRect();

    return {
        unit,
        left: Math.max(-reach, (width - visible) / 2),
        hidden: hiddenLevels(
            levelYs,
            unit,
            svg.getBoundingClientRect().top,
            clip,
            caption,
        ),
    };
}

/**
 * Angka mm di samping setiap garis skala putus-putus layar detail — 2, 4, 6, 8, 10,
 * dihitung dari leher gigi ke arah akar (`detailScaleLevels`). Angka berada di ujung kiri garis yang terlihat (gambar gigi
 * dipotong selebar kolomnya), jadi tidak menimpa gigi; ukurannya dihitung ulang dari skala gambar agar tetap 12 px di
 * layar. Angka yang tidak terlihat utuh di meja kerja (garis teratas gigi berakar panjang terpotong tepi meja kerja) atau
 * sebaris dengan keterangan tampak tidak ditulis, agar tidak ada angka terpotong atau bertumpuk. Dekoratif seperti gambarnya (SVG `aria-hidden`); artinya ditulis di
 * legenda.
 */
export function ToothDetailScaleLabels({ frame }: { frame: DetailLineFrame }) {
    const group = useRef<SVGGElement>(null);
    const [fit, setFit] = useState(UNMEASURED);
    const { width, reach } = frame;
    const levels = detailScaleLevels(frame);
    const levelKey = levels.map(({ y }) => y).join(',');

    useLayoutEffect(() => {
        const svg = group.current?.ownerSVGElement;
        const box = svg?.parentElement;

        if (
            svg === null ||
            svg === undefined ||
            box === null ||
            box === undefined ||
            typeof ResizeObserver === 'undefined'
        ) {
            return;
        }

        const measure = () => {
            const next = measureFit(svg, box, {
                width,
                reach,
                levelYs: levelKey.split(',').map(Number),
            });

            if (next !== null) {
                setFit(next);
            }
        };

        measure();

        const observer = new ResizeObserver(measure);
        observer.observe(svg);
        observer.observe(box);

        // Pergantian tahap (tampilan awal ↔ memilih permukaan) mengubah pemotongan figur tanpa mengubah ukurannya.
        const stage = new MutationObserver(measure);
        const workbench = svg.closest(WORKBENCH_SELECTOR);

        if (workbench !== null) {
            stage.observe(workbench, {
                attributes: true,
                attributeFilter: ['data-stage'],
            });
        }

        return () => {
            observer.disconnect();
            stage.disconnect();
        };
    }, [width, reach, levelKey]);

    return (
        <g ref={group} data-test="tooth-scale-labels">
            {levels
                .filter(({ y }) => !fit.hidden.includes(y))
                .map(({ mm, y }) => (
                    <text
                        key={mm}
                        x={fit.left + EDGE_PX / fit.unit}
                        y={y}
                        fontSize={LABEL_PX / fit.unit}
                        style={{ strokeWidth: HALO_PX / fit.unit }}
                        className="odo-scale-label"
                        data-line="scale"
                        data-test="tooth-scale-label"
                    >
                        {mm}
                    </text>
                ))}
        </g>
    );
}
