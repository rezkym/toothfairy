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
            // Lebar tata letak (tanpa transformasi miring saat penunjuk bergerak).
            const unit = svg.clientWidth / width;

            if (unit > 0) {
                // skala gambar untuk panjang pola garis merah/biru (odontogram.css `--odo-line-k`), agar garis tergambar utuh.
                svg.style.setProperty('--odo-line-k', String(unit));
                // figur memotong garis hanya bila `overflow-x` bukan visible (ponsel, tahap memilih permukaan);
                // pada tampilan awal desktop garis utuh terlihat, jadi angka berada di awal garis.
                const visible =
                    getComputedStyle(box).overflowX === 'visible'
                        ? Infinity
                        : box.clientWidth / unit;
                const workbench = svg.closest('.odo-workbench');
                // Daerah yang benar-benar tampak: meja kerja memotong isi di luar tingginya.
                const clip = workbench?.getBoundingClientRect();
                // Keterangan tampak ("Lingual") di ponsel jatuh di daerah garis: angka sebaris dengannya tidak ditulis.
                const caption = box
                    .querySelector('figcaption')
                    ?.getBoundingClientRect();
                const top = svg.getBoundingClientRect().top;
                const half = (LABEL_PX * 0.75) / 2;

                setFit({
                    unit,
                    left: Math.max(-reach, (width - visible) / 2),
                    hidden:
                        clip === undefined
                            ? []
                            : levelKey
                                  .split(',')
                                  .map(Number)
                                  .filter((y) => {
                                      const center = top + y * unit;

                                      return (
                                          center - half < clip.top ||
                                          center + half > clip.bottom ||
                                          (caption !== undefined &&
                                              center + half > caption.top &&
                                              center - half < caption.bottom)
                                      );
                                  }),
                });
            }
        };

        measure();

        const observer = new ResizeObserver(measure);
        observer.observe(svg);
        observer.observe(box);

        // Pergantian tahap (tampilan awal ↔ memilih permukaan) mengubah pemotongan figur tanpa mengubah ukurannya.
        const stage = new MutationObserver(measure);
        const workbench = svg.closest('.odo-workbench');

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
