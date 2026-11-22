import type { CSSProperties } from 'react';

import type {
    SurfaceKey,
    ToothGeometry,
} from '@/components/odontogram/tooth-anatomy';
import type {
    ToothMark,
    ToothPresence,
} from '@/components/odontogram/tooth-art';
import { paintUrl } from '@/components/odontogram/tooth-art-defs';

/** Opasitas gambar: gigi hilang = bayangan transparan, mahkota sisa akar = sangat pudar. */
const ABSENT_OPACITY = 0.16;
const REMNANT_CROWN_OPACITY = 0.08;

/** Ketebalan warna daerah dilembutkan agar kilau enamel tetap terlihat (bukan isi pekat). */
const MARK_OPACITY = {
    wholeCrown: { pending: 0.34, recorded: 0.3 },
    surface: { pending: 0.85, recorded: 0.66 },
};

/** Alur dan rigi oklusal/lingual: garis lembut dengan warna dari token. */
const GROOVE = {
    className: 'stroke-(--odo-groove)',
    opacity: 0.34,
    width: 2.4,
};
const RIDGE = { className: 'stroke-(--white)', opacity: 0.75, width: 5 };

/** Kilau enamel: lebih terang bila tanpa warna di atasnya. */
const HIGHLIGHT_OPACITY = { marked: 0.6, plain: 0.85 };

/** Garis kanal akar: halo putih di bawah garis warna perawatan. */
const CANAL = { haloOpacity: 0.7, haloWidth: 7, width: 4 };

/** Tepi gigi (kontras 3,8:1 terhadap putih); putus-putus menandai sisa akar atau gigi hilang. */
const OUTLINE = {
    width: 1,
    rootOpacity: 0.75,
    remnantDash: '3 3',
    absentWidth: 1.25,
    absentDash: '4 3',
};

function markOpacity(mark: ToothMark): number {
    const group = mark.surface === null ? 'wholeCrown' : 'surface';

    return MARK_OPACITY[group][mark.tone];
}

function RegionPath({
    id,
    geometry,
    mark,
}: {
    id: string;
    geometry: ToothGeometry;
    mark: ToothMark;
}) {
    return (
        <path
            d={
                mark.surface === null
                    ? geometry.crown
                    : geometry.regions[mark.surface]
            }
            data-surface={mark.surface ?? 'whole'}
            data-tone={mark.tone}
            className="odo-region"
            filter={mark.surface === null ? undefined : paintUrl(id, 'feather')}
            style={
                {
                    fill: mark.color,
                    '--odo-region-opacity': markOpacity(mark),
                } as CSSProperties
            }
        />
    );
}

/** Akar belakang (digelapkan), akar depan, bayangan ujung akar, dan warna akar. */
function ToothRoots({
    id,
    geometry,
    rootMarks,
}: {
    id: string;
    geometry: ToothGeometry;
    rootMarks: ToothMark[];
}) {
    const { roots, apex } = geometry;

    return (
        <>
            {roots
                .filter((root) => root.back)
                .map((root) => (
                    <path
                        key={root.d}
                        d={root.d}
                        fill={paintUrl(id, 'root')}
                        className="brightness-90"
                    />
                ))}
            {roots
                .filter((root) => !root.back)
                .map((root) => (
                    <path key={root.d} d={root.d} fill={paintUrl(id, 'root')} />
                ))}
            {apex &&
                roots.map((root) => (
                    <path
                        key={`a${root.d}`}
                        d={root.d}
                        fill={paintUrl(id, 'apex')}
                    />
                ))}
            {rootMarks.length > 0 && (
                <g clipPath={paintUrl(id, 'roots')}>
                    {rootMarks.map((mark) => (
                        <RegionPath
                            key={mark.key}
                            id={id}
                            geometry={geometry}
                            mark={mark}
                        />
                    ))}
                </g>
            )}
        </>
    );
}

/** Garis kanal menandai perawatan saluran akar di bagian dalam akar. */
function ToothCanals({
    geometry,
    canal,
}: {
    geometry: ToothGeometry;
    canal: string;
}) {
    return geometry.canals.map((d) => (
        <g key={`canal-${d}`} data-test="tooth-canal">
            <path
                d={d}
                fill="none"
                className="stroke-(--white)"
                strokeOpacity={CANAL.haloOpacity}
                strokeWidth={CANAL.haloWidth}
                strokeLinecap="round"
            />
            <path
                d={d}
                fill="none"
                stroke={canal}
                strokeWidth={CANAL.width}
                strokeLinecap="round"
                className="odo-canal"
            />
        </g>
    ));
}

/** Fosa (cekungan), alur, dan rigi di permukaan mahkota. */
function CrownDetails({
    id,
    geometry,
}: {
    id: string;
    geometry: ToothGeometry;
}) {
    return geometry.details.map((detailPath) => {
        if (detailPath.kind === 'fossa') {
            return (
                <path
                    key={detailPath.d}
                    d={detailPath.d}
                    fill={paintUrl(id, 'fossa')}
                />
            );
        }

        const style = detailPath.kind === 'groove' ? GROOVE : RIDGE;

        return (
            <path
                key={detailPath.d}
                d={detailPath.d}
                fill="none"
                className={style.className}
                strokeOpacity={style.opacity}
                strokeWidth={style.width}
                strokeLinecap="round"
                filter={paintUrl(id, 'soft')}
            />
        );
    });
}

/** Mahkota: enamel, bayang sisi, leher, detail, cusp, warna kondisi, dan kilau di atas warna. */
function ToothCrown({
    id,
    geometry,
    crownMarks,
    presence,
}: {
    id: string;
    geometry: ToothGeometry;
    crownMarks: ToothMark[];
    presence: ToothPresence;
}) {
    const { crown, cervical, cusps, highlight } = geometry;

    return (
        <g opacity={presence === 'remnant' ? REMNANT_CROWN_OPACITY : 1}>
            <path d={crown} fill={paintUrl(id, 'enamel')} />
            <path d={crown} fill={paintUrl(id, 'side')} />
            {cervical && <path d={crown} fill={paintUrl(id, 'cervical')} />}
            <g clipPath={paintUrl(id, 'clip')}>
                <CrownDetails id={id} geometry={geometry} />
                {cusps.map((cusp) => (
                    <circle
                        key={`${cusp.cx}-${cusp.cy}`}
                        cx={cusp.cx}
                        cy={cusp.cy}
                        r={cusp.r}
                        fill={paintUrl(id, 'cusp')}
                    />
                ))}
                {crownMarks.map((mark) => (
                    <RegionPath
                        key={mark.key}
                        id={id}
                        geometry={geometry}
                        mark={mark}
                    />
                ))}
                {/* Kilau enamel di atas warna: warna terasa "di dalam" permukaan gigi. */}
                <ellipse
                    cx={highlight.cx}
                    cy={highlight.cy}
                    rx={highlight.rx}
                    ry={highlight.ry}
                    transform={`rotate(${highlight.rotate} ${highlight.cx} ${highlight.cy})`}
                    className="fill-(--white)"
                    opacity={
                        crownMarks.length > 0
                            ? HIGHLIGHT_OPACITY.marked
                            : HIGHLIGHT_OPACITY.plain
                    }
                    filter={paintUrl(id, 'soft')}
                />
            </g>
        </g>
    );
}

/** Warna akar di bentuk akar (bukan mahkota), dengan tepi memudar; warna lain di mahkota. */
function splitMarks(marks: ToothMark[], geometry: ToothGeometry) {
    const visible = marks.filter(
        (mark) =>
            mark.surface === null ||
            geometry.regions[mark.surface] !== undefined,
    );

    return {
        crown: visible.filter((mark) => mark.surface !== 'root'),
        root: visible.filter((mark) => mark.surface === 'root'),
    };
}

/** Badan gigi: akar, kanal, dan mahkota; `fadeMask` memudarkan akar di layar detail. */
export function ToothBody({
    id,
    geometry,
    marks,
    presence,
    canal,
    fadeMask,
}: {
    id: string;
    geometry: ToothGeometry;
    marks: ToothMark[];
    presence: ToothPresence;
    canal: string | null;
    fadeMask: string | undefined;
}) {
    const { crown, root } = splitMarks(marks, geometry);

    return (
        <g
            className="tooth-body"
            opacity={presence === 'absent' ? ABSENT_OPACITY : 1}
            mask={fadeMask}
        >
            <ToothRoots id={id} geometry={geometry} rootMarks={root} />
            {canal !== null && (
                <ToothCanals geometry={geometry} canal={canal} />
            )}
            <ToothCrown
                id={id}
                geometry={geometry}
                crownMarks={crown}
                presence={presence}
            />
        </g>
    );
}

/** Tepi gigi; gigi hilang hanya digambar sebagai garis putus-putus mahkota. */
export function ToothOutline({
    geometry,
    presence,
    fadeMask,
}: {
    geometry: ToothGeometry;
    presence: ToothPresence;
    fadeMask: string | undefined;
}) {
    if (presence === 'absent') {
        return (
            <path
                data-test="tooth-outline"
                d={geometry.crown}
                fill="none"
                className="odo-tooth-outline"
                strokeWidth={OUTLINE.absentWidth}
                strokeDasharray={OUTLINE.absentDash}
                vectorEffect="non-scaling-stroke"
            />
        );
    }

    return (
        <g
            data-test="tooth-outline"
            fill="none"
            className="odo-tooth-outline"
            strokeWidth={OUTLINE.width}
            vectorEffect="non-scaling-stroke"
            mask={fadeMask}
        >
            {geometry.roots
                .filter((root) => !root.back)
                .map((root) => (
                    <path
                        key={root.d}
                        d={root.d}
                        strokeOpacity={OUTLINE.rootOpacity}
                        vectorEffect="non-scaling-stroke"
                    />
                ))}
            <path
                d={geometry.crown}
                vectorEffect="non-scaling-stroke"
                strokeDasharray={
                    presence === 'remnant' ? OUTLINE.remnantDash : undefined
                }
            />
        </g>
    );
}

/** Daerah klik permukaan (layar detail); padanan keyboard ada di pemilih permukaan. */
export function ToothSurfaceHitAreas({
    id,
    geometry,
    onSurfacePointer,
}: {
    id: string;
    geometry: ToothGeometry;
    onSurfacePointer: (surface: SurfaceKey) => void;
}) {
    return (Object.keys(geometry.regions) as SurfaceKey[]).map((surface) => (
        <path
            key={surface}
            d={geometry.regions[surface]}
            clipPath={paintUrl(id, surface === 'root' ? 'roots' : 'clip')}
            fill="transparent"
            className="cursor-pointer"
            data-hit={surface}
            onClick={() => onSurfacePointer(surface)}
        />
    ));
}
