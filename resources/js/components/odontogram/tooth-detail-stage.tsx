import { toothMarks } from '@/components/odontogram/odontogram-marks';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
    ToothSurfaceOption,
} from '@/components/odontogram/odontogram-options';
import { sideDepthTexts } from '@/components/odontogram/periodontal-data';
import type { AdditionalSurfaceOption } from '@/components/odontogram/periodontal-data';
import type { PeriodontalExam } from '@/components/odontogram/periodontal-exam';
import type { PeriodontalSites } from '@/components/odontogram/periodontal-path';
import type { SurfaceKey } from '@/components/odontogram/tooth-anatomy';
import { ToothDetailLineGuide } from '@/components/odontogram/tooth-detail-line-guide';
import { viewCaption } from '@/components/odontogram/tooth-detail-views';
import { ToothDetailWorkbench } from '@/components/odontogram/tooth-detail-workbench';
import { pendingMarks } from '@/components/odontogram/tooth-draft-form';
import type {
    InspectorLevel,
    ToothDraftForm,
} from '@/components/odontogram/tooth-draft-form';
import { surfaceCells } from '@/components/odontogram/tooth-surface-cells';
import { ToothSurfacePanel } from '@/components/odontogram/tooth-surface-panel';
import type { SurfaceStage } from '@/components/odontogram/tooth-surface-picker';

/** Tahap kotak permukaan mengikuti tingkat panel kanan. */
const SURFACE_STAGE: Record<InspectorLevel, SurfaceStage> = {
    root: 'hidden',
    group: 'empty',
    condition: 'ready',
};

/**
 * Bagian tengah layar detail: legenda garis + meja kerja tiga tampak gigi + pilihan cakupan dan permukaan. Warna sementara
 * (belum diterapkan) digambar di gigi bersama kondisi tercatat.
 */
export function ToothDetailStage({
    tooth,
    level,
    editable,
    form,
    entries,
    conditions,
    surfaces,
    additionalSurfaces,
    periodontal,
    periodontalExam,
    onFormChange,
}: {
    tooth: number;
    level: InspectorLevel;
    editable: boolean;
    form: ToothDraftForm;
    /** Entri gigi ini. */
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    surfaces: ToothSurfaceOption[];
    additionalSurfaces: AdditionalSurfaceOption[];
    periodontal?: PeriodontalSites;
    periodontalExam?: PeriodontalExam;
    onFormChange: (form: ToothDraftForm) => void;
}) {
    const recorded = toothMarks(entries, conditions);
    const cells = surfaceCells(tooth, additionalSurfaces);
    const labelOf = (surface: SurfaceKey) =>
        [...surfaces, ...additionalSurfaces].find(
            (item) => item.value === surface,
        )?.label ?? surface;

    function toggleSurface(surface: SurfaceKey) {
        if (
            level !== 'condition' ||
            !cells.some((cell) => cell.surface === surface)
        ) {
            return;
        }

        const picked = form.picked.includes(surface)
            ? form.picked.filter((item) => item !== surface)
            : [...form.picked, surface];

        onFormChange({ ...form, scope: 'surfaces', picked });
    }

    return (
        <ToothDetailLineGuide
            measuredSides={(['buccal', 'lingual'] as const).filter(
                (side) => periodontal?.[side] !== undefined,
            )}
            sideLabels={{
                buccal: viewCaption(tooth, 'buccal'),
                lingual: viewCaption(tooth, 'lingual'),
            }}
            onOpenProbing={
                periodontalExam?.detail.periodontal.can.update
                    ? periodontalExam.onOpen
                    : undefined
            }
            readOnly={!editable}
            picking={editable && level !== 'root'}
        >
            <ToothDetailWorkbench
                tooth={tooth}
                stage={level}
                scope={form.scope}
                editable={editable}
                marks={[...recorded.marks, ...pendingMarks(form)]}
                recorded={recorded}
                periodontal={periodontal}
                depthLabels={
                    periodontalExam === undefined
                        ? undefined
                        : sideDepthTexts(
                              periodontalExam.measurements,
                              periodontalExam.detail.periodontal.limits,
                          )
                }
                onSurfacePointer={
                    editable && level === 'condition'
                        ? toggleSurface
                        : undefined
                }
            >
                <ToothSurfacePanel
                    cells={cells}
                    stage={SURFACE_STAGE[level]}
                    form={form}
                    entries={entries}
                    conditions={conditions}
                    surfaceLabel={labelOf}
                    onFormChange={onFormChange}
                    onToggle={toggleSurface}
                />
            </ToothDetailWorkbench>
        </ToothDetailLineGuide>
    );
}
