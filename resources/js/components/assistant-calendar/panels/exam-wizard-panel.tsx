import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useEffect, useState } from 'react';

import {
    EXAM_STEPS,
    ExamStepper,
} from '@/components/assistant-calendar/panels/exam-stepper';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import type { PanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { useStepTransition } from '@/components/assistant-calendar/panels/use-step-transition';
import {
    REASON_FIELD,
    useWizardSave,
} from '@/components/assistant-calendar/panels/use-wizard-save';
import {
    computeChanges,
    firstErrorTarget,
    hasChanges,
    initialValues,
    hasRequest,
    initialVisibility,
    TREATMENT_IDS_FIELD,
} from '@/components/assistant-calendar/panels/wizard-changes';
import { WizardStepContent } from '@/components/assistant-calendar/panels/wizard-step-content';
import { ClinicalVersionAlert } from '@/components/clinical-version-alert';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type {
    CalendarAppointmentDetail,
    CalendarWizard,
    WizardStep,
} from '@/types/assistant-calendar';

type ExamWizardPanelProps = {
    detail: CalendarAppointmentDetail | null;
    detailStatus: PanelJson<CalendarAppointmentDetail>['status'];
    startStep?: WizardStep;
    isFirst: boolean;
    onClose: () => void;
    onDirtyChange: (isDirty: boolean) => void;
    onOpenHistory: (opener: HTMLElement) => void;
    onSavingChange: (saving: boolean) => void;
    onReloadDetail: () => void;
    onChanged: () => void;
    onSaved: (summary: string) => void;
    onAccessLost: (message: string) => void;
};

const LAST_STEP: WizardStep = 4;

/**
 * Panel wizard pemeriksaan (domains/08-assistant-calendar/ui.md §2.10, domains/08-assistant-calendar/ui-panels.md §3.11, D-308, D-312 U1/U2): kepala, stepper, dan kotak info tetap; hanya isi
 * langkah yang bergulir; footer Batal / Sebelumnya / Lanjut (langkah akhir Simpan). Isian awal = catatan tersimpan.
 * "Muat ulang" sesudah simpanan ditolak atau belum pasti memasang ulang isi di langkah yang sama (D-985).
 */
export function ExamWizardPanel(props: ExamWizardPanelProps) {
    const [remount, setRemount] = useState<{
        count: number;
        step: WizardStep;
    } | null>(null);

    return (
        <>
            <PanelHeader
                title={PANEL_TEXT.wizard.title}
                isFirst={props.isFirst}
                onClose={props.onClose}
            />
            {props.detail !== null && (
                <WizardBody
                    key={remount?.count ?? 0}
                    {...props}
                    detail={props.detail}
                    startStep={remount?.step ?? props.startStep}
                    isRemounted={remount !== null}
                    onReloaded={(step) =>
                        setRemount((current) => ({
                            count: (current?.count ?? 0) + 1,
                            step,
                        }))
                    }
                />
            )}
        </>
    );
}

function infoText(wizard: CalendarWizard): string {
    if (wizard.mode === 'request_change') {
        return PANEL_TEXT.wizard.infoRequestChange;
    }

    return wizard.request_fields.length > 0
        ? PANEL_TEXT.wizard.infoDirectWithRequest
        : PANEL_TEXT.wizard.infoDirect;
}

function WizardBody({
    detail,
    detailStatus,
    startStep,
    isRemounted,
    onReloaded,
    onClose,
    onDirtyChange,
    onOpenHistory,
    onSavingChange,
    onReloadDetail,
    onChanged,
    onSaved,
    onAccessLost,
}: ExamWizardPanelProps & {
    detail: CalendarAppointmentDetail;
    /** Dipasang ulang oleh "Muat ulang": fokus ke judul langkah. */
    isRemounted: boolean;
    onReloaded: (step: WizardStep) => void;
}) {
    const { wizard } = detail;
    const [values, setValues] = useState(() => initialValues(wizard.record));
    const [visibility, setVisibility] = useState(() =>
        initialVisibility(wizard),
    );
    const [choices, setChoices] = useState(
        () => wizard.record?.treatment_choices ?? [],
    );
    const [reason, setReason] = useState('');
    const [isAllDone, setAllDone] = useState(false);
    const transition = useStepTransition(startStep ?? 1);
    const step = transition.shownStep;
    const saver = useWizardSave({
        detail,
        onSavingChange,
        onAccessLost,
        onReloadDetail,
        onChanged,
        onSaved: (summary) => {
            setAllDone(true);
            onSaved(summary);
        },
    });
    const changes = computeChanges(wizard, values, visibility, choices);
    const isDirty = hasChanges(changes) || reason !== '';
    const isUnavailable = wizard.mode === 'unavailable';

    useEffect(() => {
        onDirtyChange(isDirty);
    }, [isDirty, onDirtyChange]);

    useEffect(() => () => onDirtyChange(false), [onDirtyChange]);

    // Detail yang tampil saat "Muat ulang" diklik; isi dipasang ulang hanya sesudah penggantinya datang.
    const [reloadFrom, setReloadFrom] =
        useState<CalendarAppointmentDetail | null>(null);
    const [isReloadFailed, setReloadFailed] = useState(false);

    function reload() {
        setReloadFailed(false);
        setReloadFrom(detail);
        onReloadDetail();
    }

    useEffect(() => {
        if (reloadFrom === null) {
            return;
        }

        if (detailStatus === 'error') {
            // Permintaan dianggap selesai: muat ulang lain (mis. sesudah unggah) tidak boleh membuang isian.
            setReloadFrom(null);
            setReloadFailed(true);
        } else if (detail !== reloadFrom) {
            onReloaded(transition.targetStep);
        }
    }, [detail, detailStatus, reloadFrom]);

    const { headingRef } = transition;

    useEffect(() => {
        if (isRemounted) {
            headingRef.current?.focus();
        }
    }, [isRemounted, headingRef]);

    // Galat validasi: fokus ke field galat pertama, pindah langkah bila perlu (domains/08-assistant-calendar/ui-panels.md §3.11, design/04-components/01-buttons-forms.md §5).
    const { errors, errorsVersion } = saver;
    const { shownStep, goTo } = transition;

    useEffect(() => {
        const target = firstErrorTarget(errors, REASON_FIELD);

        if (target === null) {
            return;
        }

        if (target.step === shownStep) {
            document.getElementById(target.elementId)?.focus();

            return;
        }

        goTo(target.step, target.elementId);
        // Hanya saat galat baru datang: mengetik (galat dihapus) atau pindah langkah tidak memindah fokus.
    }, [errorsVersion]);

    return (
        <>
            <div className="grid gap-4 px-4 pt-4 md:px-6">
                <ExamStepper currentStep={step} allDone={isAllDone} />
                {isUnavailable ? (
                    <Alert variant="warning">
                        <AlertTitle>
                            {PANEL_TEXT.wizard.unavailableTitle}
                        </AlertTitle>
                        <AlertDescription>
                            {PANEL_TEXT.wizard.unavailableBody}
                            {detail.visit_url !== null && (
                                <Link
                                    href={detail.visit_url}
                                    className="font-medium underline"
                                >
                                    {PANEL_TEXT.detail.openVisit}
                                </Link>
                            )}
                        </AlertDescription>
                    </Alert>
                ) : (
                    <Alert variant="info">
                        <AlertDescription>{infoText(wizard)}</AlertDescription>
                    </Alert>
                )}
            </div>
            <div
                role="region"
                aria-label={PANEL_TEXT.wizard.stepContentLabel(step)}
                tabIndex={0}
                className="min-h-0 flex-1 overflow-y-auto px-4 py-4 outline-none focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:px-6"
            >
                <div
                    key={step}
                    ref={transition.contentRef}
                    onAnimationEnd={transition.onAnimationEnd}
                    className={cn(
                        'grid gap-4 duration-(--motion-step-duration) ease-(--motion-panel-ease) motion-reduce:animate-none',
                        transition.isLeaving
                            ? 'animate-out fade-out-0 fill-mode-forwards'
                            : 'animate-in fade-in-0',
                    )}
                >
                    {saver.versionProblem !== null && (
                        <ClinicalVersionAlert
                            data-test="wizard-conflict"
                            messages={
                                isReloadFailed
                                    ? [
                                          saver.versionProblem,
                                          PANEL_TEXT.detail.loadFailed,
                                      ]
                                    : [saver.versionProblem]
                            }
                            onReload={reload}
                        />
                    )}
                    {saver.chainError !== null && (
                        <Alert variant="danger">
                            <AlertDescription>
                                {saver.chainError}
                            </AlertDescription>
                        </Alert>
                    )}
                    <h3
                        ref={transition.headingRef}
                        tabIndex={-1}
                        className="font-semibold outline-none"
                    >
                        {EXAM_STEPS[step - 1].fullTitle}
                    </h3>
                    <WizardStepContent
                        step={step}
                        detail={detail}
                        values={values}
                        choices={choices}
                        visibility={visibility}
                        reason={reason}
                        needsReason={hasRequest(changes)}
                        errors={saver.errors}
                        onValueChange={(field, value) => {
                            setValues((current) => ({
                                ...current,
                                [field]: value,
                            }));
                            saver.clearError(field);
                        }}
                        onChoicesChange={(next) => {
                            setChoices(next);
                            saver.clearError(
                                TREATMENT_IDS_FIELD,
                                `proposed_values.${TREATMENT_IDS_FIELD}`,
                            );
                        }}
                        onVisibilityChange={(field, visible) =>
                            setVisibility((current) => ({
                                ...current,
                                [field]: visible,
                            }))
                        }
                        onReasonChange={(next) => {
                            setReason(next);
                            saver.clearError('reason');
                        }}
                        onOpenHistory={onOpenHistory}
                        onFilesUploaded={() => {
                            onReloadDetail();
                            onChanged();
                        }}
                        onAccessLost={onAccessLost}
                    />
                </div>
            </div>
            <WizardFooter
                step={transition.targetStep}
                isSaveDisabled={isUnavailable}
                processing={saver.processing}
                onCancel={onClose}
                onPrevious={() =>
                    transition.goTo((transition.targetStep - 1) as WizardStep)
                }
                onNext={() =>
                    transition.goTo((transition.targetStep + 1) as WizardStep)
                }
                onSave={() => saver.save(values, visibility, reason, choices)}
            />
        </>
    );
}

/**
 * Footer wizard (domains/08-assistant-calendar/ui-panels.md §3.11): "Batal" ghost di kiri; langkah 1 tanpa "Sebelumnya" dan "Lanjut" melebar ±50%;
 * langkah 2–3 "Sebelumnya" + "Lanjut" ±37%; langkah 4 "Simpan". Panah "Lanjut" hanya saat hover/fokus keyboard.
 */
function WizardFooter({
    step,
    isSaveDisabled,
    processing,
    onCancel,
    onPrevious,
    onNext,
    onSave,
}: {
    step: WizardStep;
    isSaveDisabled: boolean;
    processing: boolean;
    onCancel: () => void;
    onPrevious: () => void;
    onNext: () => void;
    onSave: () => void;
}) {
    const isLast = step === LAST_STEP;

    return (
        <footer className="flex items-center gap-2 border-t border-border px-4 py-3 md:px-6 md:py-4">
            <Button type="button" variant="ghost" onClick={onCancel}>
                {PANEL_TEXT.wizard.cancel}
            </Button>
            <div className="flex flex-1 justify-end gap-2">
                {step > 1 && (
                    <Button
                        type="button"
                        variant="outline"
                        className="basis-3/8"
                        onClick={onPrevious}
                    >
                        {PANEL_TEXT.wizard.previous}
                    </Button>
                )}
                {isLast ? (
                    <Button
                        type="button"
                        className="basis-3/8"
                        disabled={isSaveDisabled || processing}
                        onClick={onSave}
                    >
                        {processing && <Spinner />}
                        {PANEL_TEXT.wizard.save}
                    </Button>
                ) : (
                    <Button
                        type="button"
                        className={cn(
                            'group',
                            step === 1 ? 'basis-1/2' : 'basis-3/8',
                        )}
                        onClick={onNext}
                    >
                        {PANEL_TEXT.wizard.next}
                        <ArrowRight
                            aria-hidden
                            className="hidden group-hover:block group-focus-visible:block"
                        />
                    </Button>
                )}
            </div>
        </footer>
    );
}
