import { useId } from 'react';
import type { CSSProperties } from 'react';

import { archGumGeometry } from '@/components/odontogram/arch-gum-paths';
import type {
    ArchGumGeometry,
    MeasuredTooth,
} from '@/components/odontogram/arch-gum-paths';
import { DEFAULT_SCALE_MM } from '@/components/odontogram/arch-gum-paths';
import { MorphPath } from '@/components/odontogram/morph-path';
import { roundTenth } from '@/components/odontogram/periodontal-path';
import type { PeriodontalChart } from '@/components/odontogram/periodontal-path';
import { cn } from '@/lib/utils';

/** Tepi area biru lembut (stdDeviation filter, satuan gambar). */
const BAND_BLUR = 1.2;

/** Satu garis atau area ditandai (`data-line`, `data-tooth`) hanya pada lapisan utama, bukan lapisan fokus. */
const tag = <T,>(tagged: boolean, value: T) => (tagged ? value : undefined);

/** Garis merah utuh pudar (batas gusi normal) dan, per gigi berdata, area biru, garis biru, dan garis merah tegas. */
function GumLineSet({
    gum,
    measured,
    softFilter,
    tagged,
}: {
    gum: string;
    measured: MeasuredTooth[];
    softFilter: string;
    tagged: boolean;
}) {
    return (
        <>
            <MorphPath
                d={gum}
                pathLength={1}
                className="odo-line odo-line-gum odo-line-reference"
                data-line={tag(tagged, 'gum')}
            />
            {measured.map((item) => (
                <g
                    key={item.tooth}
                    style={{ '--odo-band-at': item.at } as CSSProperties}
                >
                    <MorphPath
                        d={item.band}
                        filter={softFilter}
                        className="odo-band"
                        data-line={tag(tagged, 'band')}
                        data-tooth={tag(tagged, item.tooth)}
                    />
                    <MorphPath
                        d={item.bone}
                        pathLength={1}
                        className="odo-line odo-line-bone odo-line-measured"
                        data-line={tag(tagged, 'bone')}
                        data-tooth={tag(tagged, item.tooth)}
                    />
                    <MorphPath
                        d={item.gum}
                        pathLength={1}
                        className="odo-line odo-line-gum odo-line-measured"
                        data-line={tag(tagged, 'gum-measured')}
                        data-tooth={tag(tagged, item.tooth)}
                    />
                </g>
            ))}
        </>
    );
}

/** Filter kabur area biru dan, bila ada gigi aktif, klip selebar kolomnya untuk lapisan fokus. */
function ArchGumDefs({
    id,
    focus,
    height,
}: {
    id: string;
    focus: { x: number; width: number } | undefined;
    height: number;
}) {
    return (
        <defs>
            <filter
                id={`${id}-soft`}
                x="-10%"
                y="-50%"
                width="120%"
                height="200%"
            >
                <feGaussianBlur stdDeviation={BAND_BLUR} />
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
    );
}

/** Ukuran dan letak svg: lebar/tinggi dari `--odo-mm`, menempel di sisi gambar gigi; `--odo-line-k` = skala pola garis. */
function svgStyle(
    geometry: ArchGumGeometry,
    jaw: 'upper' | 'lower',
): CSSProperties {
    const offset = `calc(var(--odo-mm) * ${geometry.offsetMm})`;

    return {
        ...({ '--odo-line-k': String(geometry.lineK) } as CSSProperties),
        width: `calc(var(--odo-mm) * ${roundTenth(geometry.width / 10)})`,
        height: `calc(var(--odo-mm) * ${roundTenth(geometry.height / 10)})`,
        ...(jaw === 'upper' ? { bottom: offset } : { top: offset }),
    };
}

type ArchGumLinesProps = {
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
};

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
    scaleMm = DEFAULT_SCALE_MM,
    className,
}: ArchGumLinesProps) {
    const id = useId().replace(/[^a-zA-Z0-9]/g, '');

    if (quadrants.flat().length === 0) {
        return null;
    }

    const geometry = archGumGeometry({
        quadrants,
        gapMm,
        scaleMm,
        absent,
        periodontal,
    });
    const { width, height, gum, measured } = geometry;
    const focus = geometry.columns.find(({ tooth }) => tooth === focusTooth);
    const softFilter = `url(#${id}-soft)`;

    return (
        <svg
            aria-hidden="true"
            focusable="false"
            data-test={`odontogram-gum-${jaw}`}
            data-focus={focus === undefined ? undefined : focusTooth}
            viewBox={`0 0 ${roundTenth(width)} ${roundTenth(height)}`}
            preserveAspectRatio="none"
            className={cn(
                'odo-gum-lines pointer-events-none absolute left-1/2 z-1 -translate-x-1/2 overflow-visible',
                className,
            )}
            style={svgStyle(geometry, jaw)}
        >
            <g
                transform={
                    jaw === 'lower'
                        ? `matrix(1 0 0 -1 0 ${roundTenth(height)})`
                        : undefined
                }
            >
                <ArchGumDefs id={id} focus={focus} height={height} />
                {/* Semua baris memudar selama panel probing terbuka, termasuk rahang tanpa gigi aktif. */}
                <g
                    className={cn(
                        'odo-lines-layer',
                        focusTooth !== null && 'odo-lines-dim',
                    )}
                >
                    <GumLineSet
                        gum={gum}
                        measured={measured}
                        softFilter={softFilter}
                        tagged
                    />
                </g>
                {focus !== undefined && (
                    <g
                        clipPath={`url(#${id}-focus)`}
                        className="odo-lines-focus"
                    >
                        <GumLineSet
                            gum={gum}
                            measured={measured.filter(
                                (item) => item.tooth === focusTooth,
                            )}
                            softFilter={softFilter}
                            tagged={false}
                        />
                    </g>
                )}
            </g>
        </svg>
    );
}
