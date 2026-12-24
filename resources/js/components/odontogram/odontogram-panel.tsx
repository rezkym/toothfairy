import { useRef, useState } from 'react';

import { OdontogramActions } from '@/components/odontogram/odontogram-actions';
import { OdontogramAlerts } from '@/components/odontogram/odontogram-alerts';
import type {
    ArchJaw,
    ArchLayer,
} from '@/components/odontogram/odontogram-arch';
import { OdontogramChartView } from '@/components/odontogram/odontogram-chart-view';
import { OdontogramEntryList } from '@/components/odontogram/odontogram-entry-list';
import { OdontogramLegend } from '@/components/odontogram/odontogram-legend';
import { odontogramTeeth } from '@/components/odontogram/odontogram-options';
import type { StaffOdontogram } from '@/components/odontogram/odontogram-options';
import { OdontogramRequestDialog } from '@/components/odontogram/odontogram-request-dialog';
import type { OdontogramDentition } from '@/components/odontogram/dentition';
import { periodontalChart } from '@/components/odontogram/periodontal-data';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import { probingToothOrder } from '@/components/odontogram/periodontal-probing-order';
import { blockedToothLines } from '@/components/odontogram/probing-save-state';
import {
    useReloadAfterSaves,
    useSaveQueue,
} from '@/components/odontogram/save-queue';
import { ToothDetail } from '@/components/odontogram/tooth-detail';
import {
    initialDraft,
    useOdontogramDraft,
} from '@/components/odontogram/use-odontogram-draft';
import { useDentitionChoice } from '@/components/odontogram/use-dentition-choice';
import { usePeriodontalAutosave } from '@/components/odontogram/use-periodontal-autosave';
import { useProbingSession } from '@/components/odontogram/use-probing-session';
import { useToothDetailSession } from '@/components/odontogram/use-tooth-detail-session';
import { cn } from '@/lib/utils';

/** Satu permukaan kartu putih dengan batas terlihat + bayangan tegas (`odo-surface`); tidak ada kartu di dalam kartu. */
const STAGE_CLASS =
    'odo-stage odo-surface grid scroll-mt-20 gap-4 rounded-sheet p-4 md:p-6 lg:scroll-mt-18';

/**
 * Isi tab Odontogram `staff/visits/show` (domains/07-odontogram/ui.md §2.1, D-178, D-180): alert, grafik (pil tampilan dan lapisan,
 * rahang, jenis gigi), layar detail gigi, panel probing periodontal, legenda "Keterangan", daftar "Entri kunjungan ini", lalu
 * satu tombol utama — `can.update`: "Simpan" (PUT set lengkap); selain itu bila `canRequestChange`: "Ajukan perubahan" (dialog
 * alasan D-177); selain itu hanya-baca. Toast hasil dari flash server.
 */
export function OdontogramPanel({
    visitId,
    patientName,
    branchTimezone,
    odontogram,
    detail = null,
    dentition = null,
    canRequestChange,
}: {
    visitId: number;
    patientName: string;
    branchTimezone: string;
    odontogram: StaffOdontogram;
    /** Permukaan tambahan + data periodontal; null = fitur itu tidak ditawarkan. */
    detail?: OdontogramDetail | null;
    /** Jenis gigi tersimpan per pasien + saran dari umur; null = dari gigi tercatat saja. */
    dentition?: OdontogramDentition | null;
    canRequestChange: boolean;
}) {
    const canSave = odontogram.can.update;
    const canRequest = !canSave && canRequestChange;
    const editable = canSave || canRequest;
    const stage = useRef<HTMLDivElement>(null);
    const [layer, setLayer] = useState<ArchLayer>('all');
    const [jaw, setJaw] = useState<ArchJaw>('both');
    const queue = useSaveQueue();
    const draft = useOdontogramDraft({ visitId, odontogram, editable, queue });
    const autosave = usePeriodontalAutosave(
        visitId,
        detail?.periodontal.measurements ?? [],
        detail?.periodontal.versions ?? [],
        queue,
    );
    // Gigi yang gagal terkirim dikirim ulang lebih dulu, baru yang masih tertunda; sesudah muat ulang pernah dibatalkan,
    // klik berikutnya tidak mengirim ulang agar petugas tidak terkunci saat jaringan mati (D-987).
    const reload = useReloadAfterSaves(queue, (canCancel) => {
        if (canCancel) {
            autosave.retry();
        }

        autosave.flush();
    });
    const choice = useDentitionChoice({
        visitId,
        dentition,
        recordedTeeth: initialDraft(odontogram).map(
            (entry) => entry.tooth_number,
        ),
        beforeChange: autosave.flush,
        queue,
    });
    const teeth = odontogramTeeth(choice.mode);
    const toothDetail = useToothDetailSession(stage, teeth);
    const order = probingToothOrder(
        choice.mode,
        draft.draft,
        odontogram.conditions,
    );
    const probing = useProbingSession({
        stage,
        mode: choice.mode,
        order,
        jaw,
        setJaw,
        detailOpen: toothDetail.openTooth !== null,
        dismissDetail: toothDetail.dismiss,
        flush: autosave.flush,
        resetSaveState: autosave.resetSaveState,
    });
    const chart = periodontalChart(autosave.measurements);
    const exam = (data: OdontogramDetail, tooth: number) => ({
        detail: data,
        measurements: autosave.measurements.filter(
            (row) => row.tooth_number === tooth,
        ),
        onOpen: () => probing.open(tooth),
    });

    return (
        <section className="grid gap-4 md:gap-6">
            <OdontogramAlerts
                error={draft.generalError}
                startingPoint={draft.startingPoint}
                editable={editable}
                inactive={draft.inactive}
                versionProblem={draft.versionProblem}
                toothLines={
                    probing.tooth === null
                        ? blockedToothLines(autosave.blocked)
                        : []
                }
                onReload={reload}
            />
            <div
                ref={stage}
                data-odo-stage
                data-test="odontogram-stage"
                className={cn(
                    STAGE_CLASS,
                    toothDetail.openTooth !== null &&
                        'odo-stage-detail lg:flex lg:flex-col',
                )}
            >
                {toothDetail.openTooth === null ? (
                    <OdontogramChartView
                        editable={editable}
                        detail={detail}
                        ageYears={dentition?.age_years ?? null}
                        dentition={choice}
                        jaw={jaw}
                        onJawChange={setJaw}
                        layer={layer}
                        onLayerChange={setLayer}
                        entries={draft.draft}
                        conditions={odontogram.conditions}
                        invalidTeeth={draft.invalidTeeth}
                        heroTooth={toothDetail.heroTooth}
                        probing={probing}
                        probingOrder={order}
                        autosave={autosave}
                        onReload={reload}
                        onOpenTooth={toothDetail.open}
                    />
                ) : (
                    <ToothDetail
                        visitId={visitId}
                        version={odontogram.version}
                        tooth={toothDetail.openTooth}
                        teeth={teeth}
                        entries={draft.draft}
                        conditions={odontogram.conditions}
                        surfaces={odontogram.surfaces}
                        additionalSurfaces={detail?.additional_surfaces}
                        periodontal={chart[toothDetail.openTooth]}
                        periodontalExam={
                            detail === null
                                ? undefined
                                : exam(detail, toothDetail.openTooth)
                        }
                        editable={editable}
                        timeZone={branchTimezone}
                        onApply={draft.replaceTooth}
                        onSelectTooth={toothDetail.switchTo}
                        onClose={toothDetail.close}
                    />
                )}
            </div>
            {toothDetail.openTooth === null && (
                <>
                    <OdontogramLegend
                        hasPeriodontalData={Object.keys(chart).length > 0}
                        showFlags={detail !== null}
                        conditions={odontogram.conditions}
                        inactiveLabels={[
                            ...new Set(
                                draft.inactive.map(
                                    (entry) => entry.condition_label,
                                ),
                            ),
                        ]}
                    />
                    <OdontogramEntryList
                        entries={draft.draft}
                        conditions={odontogram.conditions}
                        errors={draft.errors}
                        timeZone={branchTimezone}
                    />
                </>
            )}
            {editable && (
                <OdontogramActions
                    canSave={canSave}
                    processing={draft.processing}
                    dirty={draft.dirty}
                    noChanges={draft.noChanges}
                    onSave={draft.save}
                    onRequest={draft.startRequest}
                />
            )}
            {canRequest && (
                <OdontogramRequestDialog
                    visitId={visitId}
                    patientName={patientName}
                    entries={draft.draft}
                    open={draft.requestOpen}
                    onOpenChange={draft.setRequestOpen}
                    onSubmitted={draft.resetToStored}
                />
            )}
        </section>
    );
}
