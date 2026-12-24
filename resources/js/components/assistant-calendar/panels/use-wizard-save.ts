import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import {
    panelVisitOptions,
    RECORD_SAVE_ACCESS_LOST,
} from '@/components/assistant-calendar/panels/panel-visit';
import {
    changedSections,
    computeChanges,
    fieldLabels,
    hasRequest,
    pickValues,
    savePlan,
} from '@/components/assistant-calendar/panels/wizard-changes';
import type {
    WizardValues,
    WizardVisibility,
} from '@/components/assistant-calendar/panels/wizard-changes';
import type { TreatmentChoice } from '@/components/visits/staff-visit';
import { savedVersion, UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';
import { update as updateRecord } from '@/routes/staff/visits/medical-record';
import { store as storeChangeRequest } from '@/routes/staff/visits/medical-record/change-requests';
import { update as updateVisibility } from '@/routes/staff/visits/medical-record/visibility';
import type { CalendarAppointmentDetail } from '@/types/assistant-calendar';

type Errors = Record<string, string>;
type StepKind = 'patch' | 'change_request' | 'visibility';
type ChainStep = {
    kind: StepKind;
    send: (options: Record<string, unknown>) => void;
};

export const REASON_FIELD = 'reason';

/**
 * Rantai Simpan wizard (domains/08-assistant-calendar/ui-panels.md §3.11, domains/08-assistant-calendar/backend.md §1, D-312 U2): PATCH → permintaan perubahan → PUT
 * visibilitas, satu per satu (langkah berikutnya dimulai di `onSuccess` langkah sebelumnya; kunjungan Inertia non-async
 * memutus kunjungan sync yang sedang berjalan, jadi tidak boleh paralel). `onSavingChange(true)` di awal dan `false` di
 * akhir (jeda reload kalender). Gagal di tengah: berhenti, galat di tempat, detail dimuat ulang bila sebagian sudah
 * tersimpan. 403/404: tutup tumpukan + toast.
 *
 * Hanya `PATCH` yang memakai versi (D-985): dipegang sejak wizard dipasang, diganti hanya oleh `saved_version`-nya sendiri.
 * Ditolak atau sukses tanpa versi itu menghentikan rantai dan dilaporkan lewat `versionProblem`.
 */
export function useWizardSave({
    detail,
    onSavingChange,
    onAccessLost,
    onReloadDetail,
    onChanged,
    onSaved,
}: {
    detail: CalendarAppointmentDetail;
    onSavingChange: (saving: boolean) => void;
    onAccessLost: (message: string) => void;
    onReloadDetail: () => void;
    onChanged: () => void;
    onSaved: (summary: string) => void;
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    // Naik tiap kali galat baru datang dari Simpan (bukan saat galat dihapus karena isian diketik).
    const [errorsVersion, setErrorsVersion] = useState(0);
    const [chainError, setChainError] = useState<string | null>(null);
    const [versionProblem, setVersionProblem] = useState<string | null>(null);
    const version = useRef(detail.wizard.record_version);

    function save(
        values: WizardValues,
        visibility: WizardVisibility,
        reason: string,
        choices: TreatmentChoice[],
    ): void {
        const { wizard, visit_id: visitId } = detail;
        const changes = computeChanges(wizard, values, visibility, choices);

        if (hasRequest(changes) && reason.trim() === '') {
            setErrors({ [REASON_FIELD]: PANEL_TEXT.wizard.reasonRequired });
            setErrorsVersion((version) => version + 1);

            return;
        }

        const summary = PANEL_TEXT.saveSummary(
            fieldLabels(wizard, changedSections(changes, 'direct')),
            fieldLabels(wizard, changedSections(changes, 'request')),
        );

        if (visitId === null) {
            return;
        }

        const plan = savePlan(wizard, changes);
        const steps: ChainStep[] = [];

        if (plan.patch) {
            steps.push({
                kind: 'patch',
                send: (options) =>
                    router.patch(
                        updateRecord.url(visitId),
                        {
                            ...pickValues(
                                values,
                                changes.direct,
                                changes.treatmentChoices === 'direct'
                                    ? choices
                                    : null,
                            ),
                            base_version: version.current,
                        },
                        options,
                    ),
            });
        }

        if (plan.changeRequest) {
            steps.push({
                kind: 'change_request',
                send: (options) =>
                    router.post(
                        storeChangeRequest.url(visitId),
                        {
                            proposed_values: pickValues(
                                values,
                                changes.request,
                                changes.treatmentChoices === 'request'
                                    ? choices
                                    : null,
                            ),
                            reason,
                        },
                        options,
                    ),
            });
        }

        plan.visibility.forEach((field) =>
            steps.push({
                kind: 'visibility',
                send: (options) =>
                    router.put(
                        updateVisibility.url(visitId),
                        { field, is_visible_to_patient: visibility[field] },
                        options,
                    ),
            }),
        );

        if (steps.length === 0) {
            onSaved('');

            return;
        }

        runChain(steps, summary, visitId);
    }

    /** Terima jawaban sukses `PATCH`; false bila versinya tidak ikut datang, sehingga simpanannya belum pasti. */
    function acceptRecord(page: Page, visitId: number): boolean {
        const saved = savedVersion(page, {
            kind: 'medical_record',
            visit_id: visitId,
            tooth_number: null,
            follow_up_id: null,
        });

        if (saved === null) {
            setVersionProblem(UNCERTAIN_SAVE_TEXT);

            return false;
        }

        version.current = saved;

        return true;
    }

    function runChain(
        steps: ChainStep[],
        summary: string,
        visitId: number,
    ): void {
        let isEnded = false;
        let hasSaved = false;
        const end = () => {
            if (isEnded) {
                return;
            }

            isEnded = true;
            setProcessing(false);
            onSavingChange(false);
        };
        const fail = (kind: StepKind, received: Errors) => {
            setErrors(received);
            setErrorsVersion((version) => version + 1);

            if (received.base_version !== undefined) {
                setVersionProblem(received.base_version);

                return;
            }

            const message =
                received.change_request ?? Object.values(received)[0] ?? '';

            if (hasSaved) {
                setChainError(
                    kind === 'change_request'
                        ? PANEL_TEXT.wizard.partialFailure(message)
                        : message,
                );
                onReloadDetail();
                onChanged();
            } else if (received.change_request !== undefined) {
                setChainError(received.change_request);
            }
        };
        // Langkah berakhir tanpa onSuccess/onError (mis. 500, 419; R1 #2): alert galat teknis (domains/08-assistant-calendar/ui.md §4, design/05-ux-writing.md §8).
        const failUnexpected = (kind: StepKind) => {
            const message = PANEL_TEXT.wizard.saveFailed;

            if (!hasSaved) {
                setChainError(message);

                return;
            }

            setChainError(
                kind === 'change_request'
                    ? PANEL_TEXT.wizard.partialFailure(message)
                    : message,
            );
            onReloadDetail();
            onChanged();
        };
        const run = (index: number) => {
            const step = steps[index];
            const isLast = index === steps.length - 1;
            const shared = panelVisitOptions((message) => {
                end();
                onAccessLost(message);
            }, RECORD_SAVE_ACCESS_LOST);

            let hasSucceeded = false;

            step.send({
                ...shared,
                onSuccess: (page: Page) => {
                    hasSucceeded = true;

                    if (step.kind === 'patch' && !acceptRecord(page, visitId)) {
                        end();

                        return;
                    }

                    hasSaved = true;

                    if (isLast) {
                        end();
                        onChanged();
                        onSaved(summary);

                        return;
                    }

                    run(index + 1);
                },
                onError: (received: Errors) => {
                    fail(step.kind, received);
                    end();
                },
                onNetworkError: () => {
                    const handled = shared.onNetworkError();
                    end();

                    return handled;
                },
                // Langkah yang tidak berlanjut selalu mengakhiri rantai, apa pun sebabnya (R1 #2).
                onFinish: () => {
                    if (isEnded) {
                        return;
                    }

                    if (!hasSucceeded) {
                        failUnexpected(step.kind);
                    }

                    if (!hasSucceeded || isLast) {
                        end();
                    }
                },
            });
        };

        setErrors({});
        setChainError(null);
        setVersionProblem(null);
        setProcessing(true);
        onSavingChange(true);
        run(0);
    }

    return {
        processing,
        errors,
        errorsVersion,
        chainError,
        versionProblem,
        save,
        clearError: (...fields: string[]) =>
            setErrors((current) =>
                Object.fromEntries(
                    Object.entries(current).filter(
                        ([key]) => !fields.includes(key),
                    ),
                ),
            ),
    };
}
