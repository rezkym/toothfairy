import { router } from '@inertiajs/react';
import { useState } from 'react';

import OdontogramController from '@/actions/App/Http/Controllers/Staff/OdontogramController';
import { OdontogramActions } from '@/components/odontogram/odontogram-actions';
import { OdontogramAlerts } from '@/components/odontogram/odontogram-alerts';
import { OdontogramChart } from '@/components/odontogram/odontogram-chart';
import { OdontogramEntryList } from '@/components/odontogram/odontogram-entry-list';
import { OdontogramLegend } from '@/components/odontogram/odontogram-legend';
import { OdontogramModeSwitch } from '@/components/odontogram/odontogram-mode-switch';
import {
    entryTestId,
    initialOdontogramMode,
    isInactiveCondition,
    sameEntries,
    sortEntries,
    toPayload,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    StaffOdontogram,
} from '@/components/odontogram/odontogram-options';
import { ToothConditionDialog } from '@/components/odontogram/tooth-condition-dialog';
import { RequestChangeDialog } from '@/components/visits/request-change-dialog';

/** Kunci galat 422 simpan (`entries.N.*`) atau ajukan (`proposed_values.odontogram.N.*`), D-178. */
const ERROR_KEY = /^(?:entries|proposed_values\.odontogram)\.(\d+)\./;

/** Entri kunjungan ini; tanpa entri → salinan kondisi terakhir sebagai titik awal [PRD ODONTO-04, D-180 c]. */
function initialDraft(odontogram: StaffOdontogram): OdontogramDraftEntry[] {
    if (odontogram.entries.length > 0) {
        return odontogram.entries.map((entry) => ({
            ...entry,
            recorded_on: null,
        }));
    }

    return odontogram.latest.map((entry) => ({ ...entry }));
}

function focusTooth(tooth: number) {
    document
        .querySelector<HTMLElement>(`[data-test="tooth-${tooth}"]`)
        ?.focus();
}

/**
 * Isi tab Odontogram `staff/visits/show` (design/04 §12, design/06 §4, D-178, D-180): alert titik awal/kondisi tidak
 * tersedia/galat, pengalih "Jenis gigi", grafik, legenda "Keterangan", daftar "Entri kunjungan ini", lalu satu tombol
 * utama — `can.update` (dokter/asisten berdelegasi odontogram): "Simpan" → PUT set lengkap; selain itu bila
 * `canRequestChange`: "Ajukan perubahan" → dialog alasan D-177 dengan `proposed_values.odontogram`; selain itu hanya-baca.
 * Toast hasil dari flash server.
 */
export function OdontogramPanel({
    visitId,
    patientName,
    branchTimezone,
    odontogram,
    canRequestChange,
}: {
    visitId: number;
    patientName: string;
    branchTimezone: string;
    odontogram: StaffOdontogram;
    canRequestChange: boolean;
}) {
    const canSave = odontogram.can.update;
    const canRequest = !canSave && canRequestChange;
    const editable = canSave || canRequest;
    const stored = odontogram.entries.map((entry) => ({
        ...entry,
        recorded_on: null,
    }));
    const [draft, setDraft] = useState(() => initialDraft(odontogram));
    const [mode, setMode] = useState<OdontogramMode>(() =>
        initialOdontogramMode(
            initialDraft(odontogram).map((entry) => entry.tooth_number),
        ),
    );
    const [openTooth, setOpenTooth] = useState<number | null>(null);
    const [toothDialogOpen, setToothDialogOpen] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [noChanges, setNoChanges] = useState(false);
    const [requestOpen, setRequestOpen] = useState(false);

    const dirty = editable && !sameEntries(draft, stored);
    const startingPoint =
        odontogram.entries.length === 0 && odontogram.latest.length > 0;
    const inactive = sortEntries(draft).filter((entry) =>
        isInactiveCondition(entry, odontogram.conditions),
    );
    const invalidTeeth = sortEntries(draft)
        .filter((entry) => errors[entryTestId('odontogram-entry', entry)])
        .map((entry) => entry.tooth_number);

    function clearFeedback() {
        setErrors({});
        setGeneralError(null);
        setNoChanges(false);
    }

    /** Galat server dipetakan ke baris draf (indeks = urutan kanonik body) + alert ringkas; fokus ke gigi pertama. */
    function showErrors(received: Record<string, string>) {
        const sorted = sortEntries(draft);
        const rows: Record<string, string> = {};

        for (const [key, message] of Object.entries(received)) {
            const entry = sorted[Number(ERROR_KEY.exec(key)?.[1] ?? -1)];

            if (entry !== undefined) {
                rows[entryTestId('odontogram-entry', entry)] ??= message;
            }
        }

        setErrors(rows);
        setGeneralError(Object.values(received)[0] ?? null);
        const first = sorted.find(
            (entry) => rows[entryTestId('odontogram-entry', entry)],
        );

        if (first !== undefined) {
            requestAnimationFrame(() => focusTooth(first.tooth_number));
        }
    }

    function save() {
        router.put(
            OdontogramController.update.url(visitId),
            { entries: toPayload(draft) },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    clearFeedback();
                },
                onError: showErrors,
                onFinish: () => setProcessing(false),
            },
        );
    }

    function startRequest() {
        clearFeedback();

        if (sameEntries(draft, stored)) {
            setNoChanges(true);

            return;
        }

        setRequestOpen(true);
    }

    return (
        <section className="grid gap-4 md:gap-6">
            <OdontogramAlerts
                error={generalError}
                startingPoint={startingPoint}
                editable={editable}
                inactive={inactive}
            />

            <div className="grid gap-4">
                <OdontogramModeSwitch mode={mode} onChange={setMode} />

                <OdontogramChart
                    mode={mode}
                    entries={draft}
                    conditions={odontogram.conditions}
                    invalidTeeth={invalidTeeth}
                    onOpenTooth={(tooth) => {
                        setOpenTooth(tooth);
                        setToothDialogOpen(true);
                    }}
                />
            </div>

            <OdontogramLegend
                conditions={odontogram.conditions}
                inactiveLabels={[
                    ...new Set(inactive.map((entry) => entry.condition_label)),
                ]}
            />

            <OdontogramEntryList
                entries={draft}
                conditions={odontogram.conditions}
                errors={errors}
                timeZone={branchTimezone}
            />

            {editable && (
                <OdontogramActions
                    canSave={canSave}
                    processing={processing}
                    dirty={dirty}
                    noChanges={noChanges}
                    onSave={save}
                    onRequest={startRequest}
                />
            )}

            <ToothConditionDialog
                open={toothDialogOpen}
                toothNumber={openTooth}
                entries={draft.filter(
                    (entry) => entry.tooth_number === openTooth,
                )}
                conditions={odontogram.conditions}
                surfaces={odontogram.surfaces}
                editable={editable}
                onApply={(tooth, entries) => {
                    clearFeedback();
                    setDraft([
                        ...draft.filter(
                            (entry) => entry.tooth_number !== tooth,
                        ),
                        ...entries,
                    ]);
                }}
                onOpenChange={setToothDialogOpen}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();

                    if (openTooth !== null) {
                        focusTooth(openTooth);
                    }
                }}
            />

            {canRequest && (
                <RequestChangeDialog
                    visitId={visitId}
                    patientName={patientName}
                    changes={{
                        fields: [{ key: 'odontogram', label: 'Odontogram' }],
                        proposedValues: { odontogram: toPayload(draft) },
                    }}
                    open={requestOpen}
                    onOpenChange={setRequestOpen}
                    onSubmitted={() => setDraft(initialDraft(odontogram))}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        document
                            .querySelector<HTMLElement>(
                                '[data-test="odontogram-request-change-button"]',
                            )
                            ?.focus();
                    }}
                />
            )}
        </section>
    );
}
