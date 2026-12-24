import { useState } from 'react';
import type { CSSProperties, PointerEvent, ReactNode } from 'react';

import type { toothMarks } from '@/components/odontogram/odontogram-marks';
import { toothGeometry } from '@/components/odontogram/tooth-anatomy';
import type {
    SurfaceKey,
    ToothView,
} from '@/components/odontogram/tooth-anatomy';
import { ToothArt } from '@/components/odontogram/tooth-art';
import type {
    ToothArtProps,
    ToothMark,
} from '@/components/odontogram/tooth-art';
import { detailLineOvershootMm } from '@/components/odontogram/tooth-detail-lines';
import {
    DETAIL_VIEWS,
    viewCaption,
} from '@/components/odontogram/tooth-detail-views';
import type { PeriodontalSites } from '@/components/odontogram/periodontal-path';
import type { ToothDraftForm } from '@/components/odontogram/tooth-draft-form';
import { cn } from '@/lib/utils';

type Recorded = ReturnType<typeof toothMarks>;
type DepthLabels = ToothArtProps['depthLabels'];

/** Akar yang dipudarkan penuh ditarik keluar tampak (mm → variabel CSS `--odo-detail-mm`). */
const pullBy = (hiddenRootMm: number) =>
    `calc(var(--odo-detail-mm) * ${-hiddenRootMm})`;

/** Ruang tambahan (mm) agar puncak poket dalam tidak keluar dari tampak (`--odo-line-room`); oklusal tidak punya garis. */
function lineRoomMm(
    geometry: ReturnType<typeof toothGeometry>,
    view: ToothView,
    periodontal: PeriodontalSites | undefined,
): number {
    const side = view === 'lingual' ? 'lingual' : 'buccal';

    if (geometry.lines === null || view === 'occlusal') {
        return 0;
    }

    return detailLineOvershootMm(
        geometry.lines.frame,
        geometry.hiddenRoot,
        periodontal?.[side],
        periodontal?.recession?.[side],
    );
}

function DetailViewFigure({
    tooth,
    view,
    flipY,
    cell,
    marks,
    recorded,
    periodontal,
    depthLabels,
    onSurfacePointer,
}: {
    tooth: number;
    view: ToothView;
    flipY: boolean;
    cell: string;
    marks: ToothMark[];
    recorded: Recorded;
    periodontal?: PeriodontalSites;
    depthLabels?: DepthLabels;
    onSurfacePointer?: (surface: SurfaceKey) => void;
}) {
    const geometry = toothGeometry(tooth, view, flipY);
    const pull = pullBy(geometry.hiddenRoot);

    return (
        <figure
            data-odo-detail-view={view}
            className={cn(
                'odo-detail-view relative flex flex-col items-center',
                cell,
            )}
            style={
                {
                    '--odo-line-room': lineRoomMm(geometry, view, periodontal),
                } as CSSProperties
            }
        >
            <ToothArt
                number={tooth}
                view={view}
                flipY={flipY}
                detail
                gum={view !== 'occlusal'}
                marks={marks}
                presence={recorded.presence}
                canal={recorded.canal}
                periodontal={periodontal}
                depthLabels={depthLabels}
                onSurfacePointer={onSurfacePointer}
                className="odo-tooth-art relative z-1"
                style={{
                    width: `calc(var(--odo-detail-mm) * ${geometry.widthMm})`,
                    marginTop: view === 'buccal' ? pull : undefined,
                    marginBottom: view === 'lingual' ? pull : undefined,
                }}
            />
            <figcaption className="odo-view-caption text-xs text-muted-foreground">
                {viewCaption(tooth, view)}
            </figcaption>
        </figure>
    );
}

/**
 * Meja kerja layar detail: tiga tampak gigi (bukal, oklusal, lingual) dan, di dalam elemen yang sama, kotak permukaan
 * (`children`). Gigi miring halus mengikuti penunjuk tetikus (variabel CSS `--odo-tilt-x/y`; sentuhan tidak memicu).
 */
export function ToothDetailWorkbench({
    tooth,
    stage,
    scope,
    editable,
    marks,
    recorded,
    periodontal,
    depthLabels,
    onSurfacePointer,
    children,
}: {
    tooth: number;
    stage: string;
    scope: ToothDraftForm['scope'];
    editable: boolean;
    marks: ToothMark[];
    recorded: Recorded;
    periodontal?: PeriodontalSites;
    depthLabels?: DepthLabels;
    onSurfacePointer?: (surface: SurfaceKey) => void;
    children: ReactNode;
}) {
    const [tilt, setTilt] = useState({ x: 0, y: 0 });

    function onPointerMove(event: PointerEvent<HTMLDivElement>) {
        if (event.pointerType !== 'mouse') {
            return;
        }

        const rect = event.currentTarget.getBoundingClientRect();

        setTilt({
            x: (event.clientX - rect.left) / rect.width - 0.5,
            y: (event.clientY - rect.top) / rect.height - 0.5,
        });
    }

    return (
        <div
            data-odo-hero
            data-stage={editable ? stage : 'root'}
            data-scope={scope}
            className={cn(
                'odo-workbench relative grid lg:min-h-0 lg:flex-1',
                !editable && 'odo-workbench-readonly',
            )}
            style={
                {
                    '--odo-tilt-x': tilt.x,
                    '--odo-tilt-y': tilt.y,
                } as CSSProperties
            }
            onPointerMove={onPointerMove}
            onPointerLeave={() => setTilt({ x: 0, y: 0 })}
        >
            {DETAIL_VIEWS.map(({ view, flipY, cell }) => (
                <DetailViewFigure
                    key={`${tooth}-${view}`}
                    tooth={tooth}
                    view={view}
                    flipY={flipY}
                    cell={cell}
                    marks={marks}
                    recorded={recorded}
                    periodontal={periodontal}
                    depthLabels={depthLabels}
                    onSurfacePointer={onSurfacePointer}
                />
            ))}
            {editable && children}
        </div>
    );
}
