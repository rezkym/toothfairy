import { OdontogramArch } from '@/components/odontogram/odontogram-arch';
import type {
    ArchJaw,
    ArchLayer,
} from '@/components/odontogram/odontogram-arch';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { periodontalChart } from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import { PeriodontalProbingPanel } from '@/components/odontogram/periodontal-probing-panel';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import { cn } from '@/lib/utils';

/** Probing berbagi ruang: panel kiri lebar tetap di dalam kartu, grafik memakai sisa lebar (tanpa scroll horizontal). */
const SHARED_COLUMNS = 'lg:grid-cols-(--odo-shared-columns)';

/** Tinggi sel panel probing di desktop: mengikuti layar, tidak kurang dari 28rem dan tidak lebih dari 36rem. */
const PROBE_CELL_HEIGHT = 'lg:h-(--odo-probe-cell-height)';

type ProbingState = {
    tooth: number;
    closing: boolean;
    editable: boolean;
    saveState: ProbingSaveState;
    toothLines: string[];
    isBlocked: boolean;
    onReload: () => void;
    previousTooth: number | null;
    nextTooth: number | null;
    onChange: (rows: PeriodontalMeasurement[]) => void;
    onNext: () => void;
    onPrevious: () => void;
    onRetry: () => void;
    onClose: () => void;
};

/**
 * Grafik odontogram; saat probing dibuka, panel probing di kiri dan grafik diskalakan ulang ke sisi mulut gigi aktif
 * (`focusTooth`).
 */
export function OdontogramCanvas({
    mode,
    jaw,
    layer,
    entries,
    conditions,
    invalidTeeth,
    heroTooth,
    detail,
    measurements,
    focusTooth,
    probing,
    onOpenTooth,
}: {
    mode: OdontogramMode;
    jaw: ArchJaw;
    layer: ArchLayer;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    invalidTeeth: number[];
    heroTooth: number | null;
    detail: OdontogramDetail | null;
    measurements: PeriodontalMeasurement[];
    focusTooth: number | null;
    /** Panel probing; null = tertutup. */
    probing: ProbingState | null;
    onOpenTooth: (tooth: number, element: HTMLElement) => void;
}) {
    return (
        <div
            data-test="odontogram-canvas"
            className={cn(
                'odo-canvas grid min-w-0 gap-5',
                probing !== null && detail !== null && SHARED_COLUMNS,
            )}
        >
            {detail !== null && probing !== null && (
                <div
                    data-odo-probe-cell
                    className={cn('relative z-10', PROBE_CELL_HEIGHT)}
                >
                    <PeriodontalProbingPanel
                        detail={detail}
                        measurements={measurements.filter(
                            (row) => row.tooth_number === probing.tooth,
                        )}
                        {...probing}
                    />
                </div>
            )}
            <div className="min-w-0 self-center">
                <OdontogramArch
                    mode={mode}
                    jaw={jaw}
                    entries={entries}
                    conditions={conditions}
                    invalidTeeth={invalidTeeth}
                    heroTooth={heroTooth}
                    onOpenTooth={onOpenTooth}
                    layer={layer}
                    periodontal={
                        detail === null
                            ? undefined
                            : periodontalChart(measurements)
                    }
                    measurements={detail === null ? undefined : measurements}
                    focusTooth={focusTooth}
                    focusSide={
                        focusTooth === null ? null : toothInfo(focusTooth).side
                    }
                />
            </div>
        </div>
    );
}
