import { MorphPath } from '@/components/odontogram/morph-path';
import { bandD, pathD } from '@/components/odontogram/periodontal-path';
import type { PeriodontalSites } from '@/components/odontogram/periodontal-path';
import type {
    ToothGeometry,
    ToothView,
} from '@/components/odontogram/tooth-anatomy';
import { paintUrl } from '@/components/odontogram/tooth-art-defs';
import {
    detailBonePath,
    detailDepthLabelPoints,
    detailGumPath,
} from '@/components/odontogram/tooth-detail-lines';
import type { DetailLineFrame } from '@/components/odontogram/tooth-detail-lines';
import { cn } from '@/lib/utils';

/** Angka kedalaman poket per sisi, urutan [distal, tengah, mesial]; `null` = situs belum diukur. */
export type DepthLabels = Partial<
    Record<'buccal' | 'lingual', (string | null)[]>
>;

export type DetailLines = {
    gum: string;
    scale: string[];
    frame: DetailLineFrame;
    /** `null` bila sisi tampak ini belum punya data poket. */
    bone: string | null;
    band: string | null;
    labels: { x: number; y: number; text: string }[];
};

/** Angka per situs berpasangan dengan titiknya; urutan data [distal, tengah, mesial] → urutan layar (sama dengan `screenDepths`). */
function depthLabelsFor(
    frame: DetailLineFrame,
    sites: number[],
    recession: number[] | undefined,
    texts: (string | null)[] | undefined,
): DetailLines['labels'] {
    if (texts === undefined) {
        return [];
    }

    const onScreen = frame.mesialLeft ? [...texts].reverse() : texts;

    return detailDepthLabelPoints(frame, sites, recession).flatMap(
        ([x, y], index) => {
            const text = onScreen[index];

            return text == null ? [] : [{ x, y, text }];
        },
    );
}

/**
 * Garis layar detail satu gigi. Garis biru, area biru, dan angka hanya bila sisi tampak ini punya data poket; tanpa
 * data = garis merah pudar saja (batas gusi normal), tanpa garis biru acuan (ilustrasi harus dari data).
 */
export function detailLinesFor(
    geometry: ToothGeometry,
    view: ToothView,
    periodontal: PeriodontalSites | undefined,
    depthLabels: DepthLabels | undefined,
): DetailLines | null {
    const base = geometry.lines;

    if (base === null) {
        return null;
    }

    const side = view === 'lingual' ? 'lingual' : 'buccal';
    const sites = periodontal?.[side];

    if (sites === undefined) {
        return { ...base, bone: null, band: null, labels: [] };
    }

    const recession = periodontal?.recession?.[side];
    const gum = detailGumPath(base.frame, recession);
    const bone = detailBonePath(base.frame, sites, recession);

    return {
        ...base,
        gum: pathD(gum),
        bone: pathD(bone),
        band: bandD(gum, bone),
        labels: depthLabelsFor(
            base.frame,
            sites,
            recession,
            depthLabels?.[side],
        ),
    };
}

/** Skala mm putus-putus di belakang gigi. */
export function ToothScaleLines({ scale }: { scale: string[] }) {
    return (
        <g data-test="tooth-detail-scale">
            {scale.map((d) => (
                <g key={d}>
                    <path d={d} className="odo-scale-line" data-line="scale" />
                    <path
                        d={d}
                        className="odo-line-hit"
                        data-line-hit="scale"
                    />
                </g>
            ))}
        </g>
    );
}

/** Garis gusi, dasar poket, dan area di antaranya, beserta daerah sorot dan angka kedalaman. */
export function ToothGumLines({
    id,
    lines,
}: {
    id: string;
    lines: DetailLines;
}) {
    const { gum, bone, band, labels } = lines;

    return (
        <g data-test="tooth-detail-lines">
            {band !== null && (
                <MorphPath
                    d={band}
                    className="odo-band odo-band-detail"
                    filter={paintUrl(id, 'soft')}
                    data-line="band"
                />
            )}
            {bone !== null && (
                <MorphPath
                    d={bone}
                    pathLength={1}
                    className="odo-line odo-line-bone odo-line-measured"
                    data-line="bone"
                />
            )}
            <MorphPath
                d={gum}
                pathLength={1}
                className={cn(
                    'odo-line odo-line-gum',
                    bone === null ? 'odo-line-reference' : 'odo-line-measured',
                )}
                data-line="gum"
            />
            {/* Daerah penunjuk lebar (tak terlihat) agar garis tipis bisa disorot dari gambar. */}
            {band !== null && (
                <path
                    d={band}
                    className="odo-line-hit-area"
                    data-line-hit="band"
                />
            )}
            {bone !== null && (
                <path d={bone} className="odo-line-hit" data-line-hit="bone" />
            )}
            <path d={gum} className="odo-line-hit" data-line-hit="gum" />
            {labels.map(({ x, y, text }) => (
                <text
                    key={`depth-${x}`}
                    x={x}
                    y={y}
                    className="odo-depth-label"
                    data-line="band"
                    data-test="tooth-depth-label"
                >
                    {text}
                </text>
            ))}
        </g>
    );
}
