import type { ToothGeometry } from '@/components/odontogram/tooth-anatomy';

/** Rujukan paint server (gradien, mask, filter) di dalam SVG gigi yang sama. */
export const paintUrl = (id: string, name: string) => `url(#${id}-${name})`;

/** Titik gradien: warna lewat kelas `stop-color` (token `--odo-*` di odontogram.css), opasitas opsional. */
type Stop = { offset: number; className: string; opacity?: number };

/** Kabur lembut kilau/alur (`soft`) dan tepi warna daerah permukaan (`feather`), satuan gambar. */
const SOFT_BLUR = 2.4;
const FEATHER_BLUR = 3.4;

const WHITE = '[stop-color:var(--white)]';

const ENAMEL_STOPS: Stop[] = [
    { offset: 0, className: WHITE },
    { offset: 0.45, className: '[stop-color:var(--odo-enamel-light)]' },
    { offset: 0.74, className: '[stop-color:var(--odo-enamel-mid)]' },
    { offset: 1, className: '[stop-color:var(--odo-enamel-shade)]' },
];

const ENAMEL_SIDE = '[stop-color:var(--odo-enamel-side)]';

/** Bayang sisi mahkota: gelap di tepi kiri dan kanan, bening di tengah. */
const SIDE_STOPS: Stop[] = [
    { offset: 0, className: ENAMEL_SIDE, opacity: 0.26 },
    { offset: 0.26, className: ENAMEL_SIDE, opacity: 0 },
    { offset: 0.7, className: ENAMEL_SIDE, opacity: 0 },
    { offset: 1, className: ENAMEL_SIDE, opacity: 0.3 },
];

const ROOT_STOPS: Stop[] = [
    { offset: 0, className: '[stop-color:var(--odo-root-edge)]' },
    { offset: 0.32, className: '[stop-color:var(--odo-root-light)]' },
    { offset: 0.5, className: '[stop-color:var(--odo-root-center)]' },
    { offset: 0.84, className: '[stop-color:var(--odo-root-mid)]' },
    { offset: 1, className: '[stop-color:var(--odo-root-edge-far)]' },
];

/** Gradien yang memudar dari satu warna ke bening. */
const fadingStops = (className: string, opacity: number): Stop[] => [
    { offset: 0, className, opacity },
    { offset: 1, className, opacity: 0 },
];

const CERVICAL_STOPS = fadingStops('[stop-color:var(--odo-cervical)]', 0.95);
const APEX_STOPS = fadingStops('[stop-color:var(--odo-apex)]', 0.32);
const CUSP_STOPS = fadingStops(WHITE, 0.95);
const FOSSA_STOPS = fadingStops('[stop-color:var(--odo-fossa)]', 0.4);

function GradientStops({ stops }: { stops: Stop[] }) {
    return stops.map(({ offset, className, opacity }) => (
        <stop
            key={offset}
            offset={offset}
            className={className}
            stopOpacity={opacity}
        />
    ));
}

type Axis = { x1: number; y1: number; x2: number; y2: number };

function EnamelGradients({ id }: { id: string }) {
    return (
        <>
            <radialGradient id={`${id}-enamel`} cx="0.36" cy="0.32" r="0.8">
                <GradientStops stops={ENAMEL_STOPS} />
            </radialGradient>
            <linearGradient id={`${id}-side`} x1="0" x2="1" y1="0" y2="0">
                <GradientStops stops={SIDE_STOPS} />
            </linearGradient>
        </>
    );
}

function RootGradients({
    id,
    cervical,
    apex,
}: {
    id: string;
    cervical: Axis | null;
    apex: Axis | null;
}) {
    return (
        <>
            <linearGradient id={`${id}-root`} x1="0" x2="1" y1="0" y2="0">
                <GradientStops stops={ROOT_STOPS} />
            </linearGradient>
            {cervical && (
                <linearGradient
                    id={`${id}-cervical`}
                    gradientUnits="userSpaceOnUse"
                    {...cervical}
                >
                    <GradientStops stops={CERVICAL_STOPS} />
                </linearGradient>
            )}
            {apex && (
                <linearGradient
                    id={`${id}-apex`}
                    gradientUnits="userSpaceOnUse"
                    {...apex}
                >
                    <GradientStops stops={APEX_STOPS} />
                </linearGradient>
            )}
        </>
    );
}

/** Mask pudar akar layar detail: hitam (tersembunyi) di ujung akar → putih (tampak) di dekat leher. */
function FadeMask({
    id,
    fade,
    width,
    height,
}: {
    id: string;
    fade: Axis;
    width: number;
    height: number;
}) {
    return (
        <>
            <linearGradient
                id={`${id}-fadegrad`}
                gradientUnits="userSpaceOnUse"
                {...fade}
            >
                <stop offset="0" stopColor="black" />
                <stop offset="1" className={WHITE} />
            </linearGradient>
            <mask
                id={`${id}-fade`}
                maskUnits="userSpaceOnUse"
                x={-width}
                y={-height}
                width={width * 3}
                height={height * 3}
            >
                <rect
                    x={-width}
                    y={-height}
                    width={width * 3}
                    height={height * 3}
                    fill={paintUrl(id, 'fadegrad')}
                />
            </mask>
        </>
    );
}

function SurfaceGradients({ id }: { id: string }) {
    return (
        <>
            <radialGradient id={`${id}-cusp`}>
                <GradientStops stops={CUSP_STOPS} />
            </radialGradient>
            <radialGradient id={`${id}-fossa`}>
                <GradientStops stops={FOSSA_STOPS} />
            </radialGradient>
        </>
    );
}

function ToothFilters({ id }: { id: string }) {
    return (
        <>
            <filter
                id={`${id}-soft`}
                x="-50%"
                y="-50%"
                width="200%"
                height="200%"
            >
                <feGaussianBlur stdDeviation={SOFT_BLUR} />
            </filter>
            <filter
                id={`${id}-feather`}
                x="-50%"
                y="-50%"
                width="200%"
                height="200%"
            >
                <feGaussianBlur stdDeviation={FEATHER_BLUR} />
            </filter>
        </>
    );
}

/** Gradien, mask, filter, dan clipPath yang dipakai gambar satu gigi. */
export function ToothArtDefs({
    id,
    geometry,
    fade,
}: {
    id: string;
    geometry: ToothGeometry;
    fade: Axis | null;
}) {
    return (
        <defs>
            <EnamelGradients id={id} />
            <RootGradients
                id={id}
                cervical={geometry.cervical}
                apex={geometry.apex}
            />
            {fade && (
                <FadeMask
                    id={id}
                    fade={fade}
                    width={geometry.width}
                    height={geometry.height}
                />
            )}
            <SurfaceGradients id={id} />
            <ToothFilters id={id} />
            <clipPath id={`${id}-clip`}>
                <path d={geometry.crown} />
            </clipPath>
            <clipPath id={`${id}-roots`}>
                {geometry.roots.map((root) => (
                    <path key={root.d} d={root.d} />
                ))}
            </clipPath>
        </defs>
    );
}
