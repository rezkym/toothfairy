import type {
    ArchJaw,
    ArchLayer,
} from '@/components/odontogram/odontogram-arch';
import { OdontogramCanvas } from '@/components/odontogram/odontogram-canvas';
import { OdontogramDentitionBar } from '@/components/odontogram/odontogram-dentition-bar';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { OdontogramViewBar } from '@/components/odontogram/odontogram-view-bar';
import { runOdontogramTransition } from '@/components/odontogram/odontogram-transition';
import type { DentitionBasis } from '@/components/odontogram/dentition';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import { blockedToothLines } from '@/components/odontogram/probing-save-state';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import type { useProbingSession } from '@/components/odontogram/use-probing-session';

type Probing = ReturnType<typeof useProbingSession>;

/** Pilihan jenis gigi tampilan (hasil `useDentitionChoice`). */
export type DentitionView = {
    mode: OdontogramMode;
    basis: DentitionBasis;
    canSave: boolean;
    change: (mode: OdontogramMode) => void;
    reset: () => void;
};

/** Pegangan simpan otomatis periodontal untuk panel probing. */
export type ProbingAutosave = {
    measurements: PeriodontalMeasurement[];
    saveState: ProbingSaveState;
    /** Gigi yang berhenti disimpan sampai halaman dimuat ulang, beserta pesannya. */
    blocked: ReadonlyMap<number, string>;
    change: (tooth: number, rows: PeriodontalMeasurement[]) => void;
    /** Kirim ulang semua gigi yang gagal terkirim. */
    retry: () => void;
};

/**
 * Tampilan grafik: catatan, bar pil (tampilan + lapisan), bar rahang + jenis gigi, dan kanvas grafik dengan panel probing
 * di kirinya bila dibuka.
 */
export function OdontogramChartView({
    editable,
    detail,
    ageYears,
    dentition,
    jaw,
    onJawChange,
    layer,
    onLayerChange,
    entries,
    conditions,
    invalidTeeth,
    heroTooth,
    probing,
    probingOrder,
    autosave,
    onReload,
    onOpenTooth,
}: {
    editable: boolean;
    detail: OdontogramDetail | null;
    ageYears: number | null;
    dentition: DentitionView;
    jaw: ArchJaw;
    onJawChange: (jaw: ArchJaw) => void;
    layer: ArchLayer;
    onLayerChange: (layer: ArchLayer) => void;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    invalidTeeth: number[];
    heroTooth: number | null;
    probing: Probing;
    /** Urutan klinis gigi probing (gigi hilang dilewati). */
    probingOrder: number[];
    autosave: ProbingAutosave;
    onReload: () => void;
    onOpenTooth: (tooth: number, element: HTMLElement) => void;
}) {
    const index =
        probing.tooth === null ? -1 : probingOrder.indexOf(probing.tooth);
    const current = probing.tooth;

    return (
        <>
            <h3 className="sr-only">Grafik odontogram</h3>
            <p className="odo-stage-note text-sm text-muted-foreground">
                {editable
                    ? 'Pilih gigi untuk melihat dan mencatat kondisinya.'
                    : 'Pilih gigi untuk melihat kondisinya.'}
            </p>
            {detail !== null && (
                <OdontogramViewBar
                    probing={probing.focusedTooth !== null}
                    layer={layer}
                    onProbingChange={(value) =>
                        value
                            ? probing.open(current ?? probingOrder[0])
                            : probing.close()
                    }
                    onLayerChange={onLayerChange}
                />
            )}
            <OdontogramDentitionBar
                jaw={jaw}
                mode={dentition.mode}
                basis={dentition.basis}
                ageYears={ageYears}
                canSave={dentition.canSave}
                onJawChange={(next) =>
                    void runOdontogramTransition('jaw', () => onJawChange(next))
                }
                onModeChange={dentition.change}
                onReset={dentition.reset}
            />
            <OdontogramCanvas
                mode={dentition.mode}
                jaw={jaw}
                layer={layer}
                entries={entries}
                conditions={conditions}
                invalidTeeth={invalidTeeth}
                heroTooth={heroTooth}
                detail={detail}
                measurements={autosave.measurements}
                focusTooth={probing.focusedTooth}
                onOpenTooth={onOpenTooth}
                probing={
                    current === null
                        ? null
                        : {
                              tooth: current,
                              closing: probing.closing,
                              editable: detail?.periodontal.can.update === true,
                              saveState: autosave.saveState,
                              toothLines: blockedToothLines(autosave.blocked),
                              isBlocked: autosave.blocked.has(current),
                              onReload,
                              previousTooth: probingOrder[index - 1] ?? null,
                              nextTooth: probingOrder[index + 1] ?? null,
                              onChange: (rows) =>
                                  autosave.change(current, rows),
                              onNext: () => probing.move(1),
                              onPrevious: () => probing.move(-1),
                              onRetry: autosave.retry,
                              onClose: probing.close,
                          }
                }
            />
        </>
    );
}
