import { useId } from 'react';
import type { CSSProperties } from 'react';

import type { PeriodontalSites } from '@/components/odontogram/periodontal-path';
import { toothGeometry } from '@/components/odontogram/tooth-anatomy';
import type {
    SurfaceKey,
    ToothView,
} from '@/components/odontogram/tooth-anatomy';
import {
    ToothBody,
    ToothOutline,
    ToothSurfaceHitAreas,
} from '@/components/odontogram/tooth-art-body';
import { ToothArtDefs, paintUrl } from '@/components/odontogram/tooth-art-defs';
import {
    ToothGumLines,
    ToothScaleLines,
    detailLinesFor,
} from '@/components/odontogram/tooth-art-lines';
import type { DepthLabels } from '@/components/odontogram/tooth-art-lines';
import { ToothDetailScaleLabels } from '@/components/odontogram/tooth-detail-scale';
import { cn } from '@/lib/utils';

/** Satu tanda warna di gigi: `surface = null` = seluruh mahkota. */
export type ToothMark = {
    key: string;
    surface: SurfaceKey | null;
    /** Warna CSS (nilai data klinik `#RRGGBB` atau variabel token). */
    color: string;
    tone: 'recorded' | 'pending';
};

/** Keadaan gambar: hilang/dicabut = bayangan transparan; sisa akar = mahkota pudar. */
export type ToothPresence = 'present' | 'absent' | 'remnant';

/**
 * Gambar gigi native (SVG, tanpa raster): mahkota enamel putih mengilap (gradien radial + bayangan sisi + kilau spekular),
 * akar krem (gradien linear + ujung lebih gelap), alur/cusp oklusal, dan daerah permukaan anatomis (bercak tengah, bulan
 * sabit sisi, pita tepi) yang diwarnai lembut dengan tepi memudar. Dekoratif (`aria-hidden`); arti selalu dibawa teks.
 *
 * `detail` (layar detail): kerangka sama dengan grafik (agar transisi "hero" benar-benar tumbuh), akar memudar lewat mask
 * di dalam SVG, dan (dengan `gum`) garis gusi dan skala mm di sekitar leher. Dasar poket ditampilkan jika ada data.
 */
export type ToothArtProps = {
    number: number;
    view: ToothView;
    flipY?: boolean;
    marks?: ToothMark[];
    presence?: ToothPresence;
    gum?: boolean;
    detail?: boolean;
    className?: string;
    style?: CSSProperties;
    /** Warna penanda kanal akar (perawatan saluran akar); `null` = tanpa penanda. */
    canal?: string | null;
    /** Data periodontal per sisi untuk menggambar garis dan area dasar poket. */
    periodontal?: PeriodontalSites;
    /** Angka kedalaman poket per sisi, urutan [distal, tengah, mesial]; `null` = situs belum diukur. */
    depthLabels?: DepthLabels;
    /** Klik langsung di daerah permukaan (layar detail); padanan keyboard ada di pemilih permukaan. */
    onSurfacePointer?: (surface: SurfaceKey) => void;
};

export function ToothArt({
    number,
    view,
    flipY = false,
    marks = [],
    presence = 'present',
    gum = false,
    detail = false,
    className,
    style,
    canal = null,
    periodontal,
    depthLabels,
    onSurfacePointer,
}: ToothArtProps) {
    const id = `t${useId().replace(/[^a-zA-Z0-9]/g, '')}`;
    const geometry = toothGeometry(number, view, flipY);
    const fade = detail ? geometry.fade : null;
    const fadeMask = fade === null ? undefined : paintUrl(id, 'fade');
    const lines =
        gum && detail
            ? detailLinesFor(geometry, view, periodontal, depthLabels)
            : null;

    return (
        <svg
            aria-hidden="true"
            focusable="false"
            viewBox={`0 0 ${geometry.width} ${geometry.height}`}
            data-view={view}
            className={cn('tooth-art block overflow-visible', className)}
            style={style}
        >
            <ToothArtDefs id={id} geometry={geometry} fade={fade} />
            {/* Skala mm putus-putus di belakang gigi (layar detail). */}
            {lines && <ToothScaleLines scale={lines.scale} />}
            <ToothBody
                id={id}
                geometry={geometry}
                marks={marks}
                presence={presence}
                canal={canal}
                fadeMask={fadeMask}
            />
            <ToothOutline
                geometry={geometry}
                presence={presence}
                fadeMask={fadeMask}
            />
            {/* Garis gusi, dasar poket, dan area di antaranya pada layar detail. */}
            {lines && <ToothGumLines id={id} lines={lines} />}
            {/* Angka mm di ujung kiri tiap garis skala, di atas garis agar selalu terbaca. */}
            {lines && <ToothDetailScaleLabels frame={lines.frame} />}
            {onSurfacePointer && (
                <ToothSurfaceHitAreas
                    id={id}
                    geometry={geometry}
                    onSurfacePointer={onSurfacePointer}
                />
            )}
        </svg>
    );
}
