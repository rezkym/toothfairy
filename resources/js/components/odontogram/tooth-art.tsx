import { useId } from 'react';
import type { CSSProperties } from 'react';

import { MorphPath } from '@/components/odontogram/morph-path';
import { bandD, pathD } from '@/components/odontogram/periodontal-path';
import type { PeriodontalSites } from '@/components/odontogram/periodontal-path';
import { toothGeometry } from '@/components/odontogram/tooth-anatomy';
import type {
    SurfaceKey,
    ToothView,
} from '@/components/odontogram/tooth-anatomy';
import {
    detailBonePath,
    detailDepthLabelPoints,
    detailGumPath,
} from '@/components/odontogram/tooth-detail-lines';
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

/** Ketebalan warna daerah: dilembutkan agar kilau enamel tetap terlihat (bukan isi pekat). */
function markOpacity(mark: ToothMark): number {
    if (mark.surface === null) {
        return mark.tone === 'pending' ? 0.34 : 0.3;
    }

    return mark.tone === 'pending' ? 0.85 : 0.66;
}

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
    /** angka kedalaman poket per sisi, urutan [distal, tengah, mesial]; `null` = situs belum diukur. */
    depthLabels?: Partial<Record<'buccal' | 'lingual', (string | null)[]>>;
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
    const g = toothGeometry(number, view, flipY);
    const url = (name: string) => `url(#${id}-${name})`;
    const visibleMarks = marks.filter(
        (mark) =>
            mark.surface === null || g.regions[mark.surface] !== undefined,
    );
    // akar diwarnai di bentuk akar (bukan mahkota), dengan tepi memudar.
    const crownMarks = visibleMarks.filter((mark) => mark.surface !== 'root');
    const rootMarks = visibleMarks.filter((mark) => mark.surface === 'root');
    const regionPath = (mark: ToothMark) => (
        <path
            key={mark.key}
            d={mark.surface === null ? g.crown : g.regions[mark.surface]}
            data-surface={mark.surface ?? 'whole'}
            data-tone={mark.tone}
            className="odo-region"
            filter={mark.surface === null ? undefined : url('feather')}
            style={
                {
                    fill: mark.color,
                    '--odo-region-opacity': markOpacity(mark),
                } as CSSProperties
            }
        />
    );
    const fadeRange = detail ? g.fade : null;
    const fade = fadeRange !== null;
    // garis biru + area biru hanya bila sisi tampak ini punya data poket; tanpa data = garis merah pudar
    // saja (batas gusi normal), tanpa garis biru acuan (ilustrasi harus dari data).
    const sides = view === 'lingual' ? 'lingual' : 'buccal';
    const sites = periodontal?.[sides];
    const lines =
        g.lines === null
            ? null
            : sites === undefined
              ? { ...g.lines, bone: null, band: null }
              : (() => {
                    const recession = periodontal?.recession?.[sides];
                    const gum = detailGumPath(g.lines.frame, recession);
                    const bone = detailBonePath(
                        g.lines.frame,
                        sites,
                        recession,
                    );

                    return {
                        ...g.lines,
                        gum: pathD(gum),
                        bone: pathD(bone),
                        band: bandD(gum, bone),
                    };
                })();
    const sideLabels = depthLabels?.[sides];
    // Urutan data [distal, tengah, mesial] → urutan layar kiri → kanan (sama dengan screenDepths).
    const screenLabels =
        sideLabels === undefined || g.lines === null
            ? []
            : g.lines.frame.mesialLeft
              ? [...sideLabels].reverse()
              : sideLabels;
    const labelPoints =
        g.lines === null || sites === undefined
            ? []
            : detailDepthLabelPoints(
                  g.lines.frame,
                  sites,
                  periodontal?.recession?.[sides],
              );

    return (
        <svg
            aria-hidden="true"
            focusable="false"
            viewBox={`0 0 ${g.width} ${g.height}`}
            data-view={view}
            className={cn('tooth-art block overflow-visible', className)}
            style={style}
        >
            <defs>
                <radialGradient id={`${id}-enamel`} cx="0.36" cy="0.32" r="0.8">
                    <stop offset="0" className="[stop-color:var(--white)]" />
                    <stop
                        offset="0.45"
                        className="[stop-color:var(--odo-enamel-light)]"
                    />
                    <stop
                        offset="0.74"
                        className="[stop-color:var(--odo-enamel-mid)]"
                    />
                    <stop
                        offset="1"
                        className="[stop-color:var(--odo-enamel-shade)]"
                    />
                </radialGradient>
                <linearGradient id={`${id}-side`} x1="0" x2="1" y1="0" y2="0">
                    <stop
                        offset="0"
                        className="[stop-color:var(--odo-enamel-side)]"
                        stopOpacity="0.26"
                    />
                    <stop
                        offset="0.26"
                        className="[stop-color:var(--odo-enamel-side)]"
                        stopOpacity="0"
                    />
                    <stop
                        offset="0.7"
                        className="[stop-color:var(--odo-enamel-side)]"
                        stopOpacity="0"
                    />
                    <stop
                        offset="1"
                        className="[stop-color:var(--odo-enamel-side)]"
                        stopOpacity="0.3"
                    />
                </linearGradient>
                <linearGradient id={`${id}-root`} x1="0" x2="1" y1="0" y2="0">
                    <stop
                        offset="0"
                        className="[stop-color:var(--odo-root-edge)]"
                    />
                    <stop
                        offset="0.32"
                        className="[stop-color:var(--odo-root-light)]"
                    />
                    <stop
                        offset="0.5"
                        className="[stop-color:var(--odo-root-center)]"
                    />
                    <stop
                        offset="0.84"
                        className="[stop-color:var(--odo-root-mid)]"
                    />
                    <stop
                        offset="1"
                        className="[stop-color:var(--odo-root-edge-far)]"
                    />
                </linearGradient>
                {g.cervical && (
                    <linearGradient
                        id={`${id}-cervical`}
                        gradientUnits="userSpaceOnUse"
                        {...g.cervical}
                    >
                        <stop
                            offset="0"
                            className="[stop-color:var(--odo-cervical)]"
                            stopOpacity="0.95"
                        />
                        <stop
                            offset="1"
                            className="[stop-color:var(--odo-cervical)]"
                            stopOpacity="0"
                        />
                    </linearGradient>
                )}
                {g.apex && (
                    <linearGradient
                        id={`${id}-apex`}
                        gradientUnits="userSpaceOnUse"
                        {...g.apex}
                    >
                        <stop
                            offset="0"
                            className="[stop-color:var(--odo-apex)]"
                            stopOpacity="0.32"
                        />
                        <stop
                            offset="1"
                            className="[stop-color:var(--odo-apex)]"
                            stopOpacity="0"
                        />
                    </linearGradient>
                )}
                {fadeRange && (
                    <>
                        <linearGradient
                            id={`${id}-fadegrad`}
                            gradientUnits="userSpaceOnUse"
                            {...fadeRange}
                        >
                            <stop offset="0" stopColor="black" />
                            <stop
                                offset="1"
                                className="[stop-color:var(--white)]"
                            />
                        </linearGradient>
                        <mask
                            id={`${id}-fade`}
                            maskUnits="userSpaceOnUse"
                            x={-g.width}
                            y={-g.height}
                            width={g.width * 3}
                            height={g.height * 3}
                        >
                            <rect
                                x={-g.width}
                                y={-g.height}
                                width={g.width * 3}
                                height={g.height * 3}
                                fill={url('fadegrad')}
                            />
                        </mask>
                    </>
                )}
                <radialGradient id={`${id}-cusp`}>
                    <stop
                        offset="0"
                        className="[stop-color:var(--white)]"
                        stopOpacity="0.95"
                    />
                    <stop
                        offset="1"
                        className="[stop-color:var(--white)]"
                        stopOpacity="0"
                    />
                </radialGradient>
                <radialGradient id={`${id}-fossa`}>
                    <stop
                        offset="0"
                        className="[stop-color:var(--odo-fossa)]"
                        stopOpacity="0.4"
                    />
                    <stop
                        offset="1"
                        className="[stop-color:var(--odo-fossa)]"
                        stopOpacity="0"
                    />
                </radialGradient>
                <filter
                    id={`${id}-soft`}
                    x="-50%"
                    y="-50%"
                    width="200%"
                    height="200%"
                >
                    <feGaussianBlur stdDeviation="2.4" />
                </filter>
                <filter
                    id={`${id}-feather`}
                    x="-50%"
                    y="-50%"
                    width="200%"
                    height="200%"
                >
                    <feGaussianBlur stdDeviation="3.4" />
                </filter>
                <clipPath id={`${id}-clip`}>
                    <path d={g.crown} />
                </clipPath>
                <clipPath id={`${id}-roots`}>
                    {g.roots.map((root) => (
                        <path key={root.d} d={root.d} />
                    ))}
                </clipPath>
            </defs>

            {/* Skala mm putus-putus di belakang gigi (layar detail). */}
            {gum && detail && g.lines && (
                <g data-test="tooth-detail-scale">
                    {g.lines.scale.map((d) => (
                        <g key={d}>
                            <path
                                d={d}
                                className="odo-scale-line"
                                data-line="scale"
                            />
                            <path
                                d={d}
                                className="odo-line-hit"
                                data-line-hit="scale"
                            />
                        </g>
                    ))}
                </g>
            )}

            <g
                className="tooth-body"
                opacity={presence === 'absent' ? 0.16 : 1}
                mask={fade ? url('fade') : undefined}
            >
                {g.roots
                    .filter((root) => root.back)
                    .map((root) => (
                        <path
                            key={root.d}
                            d={root.d}
                            fill={url('root')}
                            className="brightness-90"
                        />
                    ))}
                {g.roots
                    .filter((root) => !root.back)
                    .map((root) => (
                        <path key={root.d} d={root.d} fill={url('root')} />
                    ))}
                {g.apex &&
                    g.roots.map((root) => (
                        <path
                            key={`a${root.d}`}
                            d={root.d}
                            fill={url('apex')}
                        />
                    ))}

                {rootMarks.length > 0 && (
                    <g clipPath={url('roots')}>{rootMarks.map(regionPath)}</g>
                )}

                {/* Garis kanal menandai perawatan saluran akar di bagian dalam akar. */}
                {canal !== null &&
                    g.canals.map((d) => (
                        <g key={`canal-${d}`} data-test="tooth-canal">
                            <path
                                d={d}
                                fill="none"
                                className="stroke-(--white)"
                                strokeOpacity="0.7"
                                strokeWidth="7"
                                strokeLinecap="round"
                            />
                            <path
                                d={d}
                                fill="none"
                                stroke={canal}
                                strokeWidth="4"
                                strokeLinecap="round"
                                className="odo-canal"
                            />
                        </g>
                    ))}

                <g opacity={presence === 'remnant' ? 0.08 : 1}>
                    <path d={g.crown} fill={url('enamel')} />
                    <path d={g.crown} fill={url('side')} />
                    {g.cervical && <path d={g.crown} fill={url('cervical')} />}
                    <g clipPath={url('clip')}>
                        {g.details.map((detailPath) =>
                            detailPath.kind === 'fossa' ? (
                                <path
                                    key={detailPath.d}
                                    d={detailPath.d}
                                    fill={url('fossa')}
                                />
                            ) : (
                                <path
                                    key={detailPath.d}
                                    d={detailPath.d}
                                    fill="none"
                                    className={
                                        detailPath.kind === 'groove'
                                            ? 'stroke-(--odo-groove)'
                                            : 'stroke-(--white)'
                                    }
                                    strokeOpacity={
                                        detailPath.kind === 'groove'
                                            ? 0.34
                                            : 0.75
                                    }
                                    strokeWidth={
                                        detailPath.kind === 'groove' ? 2.4 : 5
                                    }
                                    strokeLinecap="round"
                                    filter={url('soft')}
                                />
                            ),
                        )}
                        {g.cusps.map((cusp) => (
                            <circle
                                key={`${cusp.cx}-${cusp.cy}`}
                                cx={cusp.cx}
                                cy={cusp.cy}
                                r={cusp.r}
                                fill={url('cusp')}
                            />
                        ))}
                        {crownMarks.map(regionPath)}
                        {/* Kilau enamel di atas warna: warna terasa "di dalam" permukaan gigi. */}
                        <ellipse
                            cx={g.highlight.cx}
                            cy={g.highlight.cy}
                            rx={g.highlight.rx}
                            ry={g.highlight.ry}
                            transform={`rotate(${g.highlight.rotate} ${g.highlight.cx} ${g.highlight.cy})`}
                            className="fill-(--white)"
                            opacity={crownMarks.length > 0 ? 0.6 : 0.85}
                            filter={url('soft')}
                        />
                    </g>
                </g>
            </g>

            {/*
             * Kontras tepi gigi terhadap putih adalah 3,8:1. Tepi putus-putus menandai sisa akar atau gigi hilang.
             */}
            {presence !== 'absent' && (
                <g
                    data-test="tooth-outline"
                    fill="none"
                    className="odo-tooth-outline"
                    strokeWidth={1}
                    vectorEffect="non-scaling-stroke"
                    mask={fade ? url('fade') : undefined}
                >
                    {g.roots
                        .filter((root) => !root.back)
                        .map((root) => (
                            <path
                                key={root.d}
                                d={root.d}
                                strokeOpacity={0.75}
                                vectorEffect="non-scaling-stroke"
                            />
                        ))}
                    <path
                        d={g.crown}
                        vectorEffect="non-scaling-stroke"
                        strokeDasharray={
                            presence === 'remnant' ? '3 3' : undefined
                        }
                    />
                </g>
            )}

            {presence === 'absent' && (
                <path
                    data-test="tooth-outline"
                    d={g.crown}
                    fill="none"
                    className="odo-tooth-outline"
                    strokeWidth={1.25}
                    strokeDasharray="4 3"
                    vectorEffect="non-scaling-stroke"
                />
            )}

            {/* Garis gusi, dasar poket, dan area di antaranya pada layar detail. */}
            {gum && detail && lines && (
                <g data-test="tooth-detail-lines">
                    {lines.band !== null && (
                        <MorphPath
                            d={lines.band}
                            className="odo-band odo-band-detail"
                            filter={url('soft')}
                            data-line="band"
                        />
                    )}
                    {lines.bone !== null && (
                        <MorphPath
                            d={lines.bone}
                            pathLength={1}
                            className="odo-line odo-line-bone odo-line-measured"
                            data-line="bone"
                        />
                    )}
                    <MorphPath
                        d={lines.gum}
                        pathLength={1}
                        className={cn(
                            'odo-line odo-line-gum',
                            lines.bone === null
                                ? 'odo-line-reference'
                                : 'odo-line-measured',
                        )}
                        data-line="gum"
                    />
                    {/* daerah penunjuk lebar (tak terlihat) agar garis tipis bisa disorot dari gambar. */}
                    {lines.band !== null && (
                        <path
                            d={lines.band}
                            className="odo-line-hit-area"
                            data-line-hit="band"
                        />
                    )}
                    {lines.bone !== null && (
                        <path
                            d={lines.bone}
                            className="odo-line-hit"
                            data-line-hit="bone"
                        />
                    )}
                    <path
                        d={lines.gum}
                        className="odo-line-hit"
                        data-line-hit="gum"
                    />
                    {labelPoints.map(([x, y], index) => {
                        const label = screenLabels[index];

                        return (
                            label != null && (
                                <text
                                    key={`depth-${x}`}
                                    x={x}
                                    y={y}
                                    className="odo-depth-label"
                                    data-line="band"
                                    data-test="tooth-depth-label"
                                >
                                    {label}
                                </text>
                            )
                        );
                    })}
                </g>
            )}
            {/* angka mm di ujung kiri tiap garis skala, di atas garis agar selalu terbaca. */}
            {gum && detail && g.lines && (
                <ToothDetailScaleLabels frame={g.lines.frame} />
            )}

            {onSurfacePointer &&
                (Object.keys(g.regions) as SurfaceKey[]).map((surface) => (
                    <path
                        key={surface}
                        d={g.regions[surface]}
                        clipPath={url(surface === 'root' ? 'roots' : 'clip')}
                        fill="transparent"
                        className="cursor-pointer"
                        data-hit={surface}
                        onClick={() => onSurfacePointer(surface)}
                    />
                ))}
        </svg>
    );
}
