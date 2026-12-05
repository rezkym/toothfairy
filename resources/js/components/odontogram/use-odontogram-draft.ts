import { router } from '@inertiajs/react';
import { useState } from 'react';

import OdontogramController from '@/actions/App/Http/Controllers/Staff/OdontogramController';
import {
    entryTestId,
    isInactiveCondition,
    sameEntries,
    sortEntries,
    toPayload,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    StaffOdontogram,
} from '@/components/odontogram/odontogram-options';
import { focusToothButton } from '@/components/odontogram/odontogram-style';

/** Kunci galat 422 simpan (`entries.N.*`) atau ajukan (`proposed_values.odontogram.N.*`), D-178. */
const ERROR_KEY = /^(?:entries|proposed_values\.odontogram)\.(\d+)\./;

/** Entri kunjungan ini; tanpa entri → salinan kondisi terakhir sebagai titik awal [PRD ODONTO-04, D-180 c]. */
export function initialDraft(
    odontogram: StaffOdontogram,
): OdontogramDraftEntry[] {
    if (odontogram.entries.length > 0) {
        return odontogram.entries.map((entry) => ({
            ...entry,
            recorded_on: null,
        }));
    }

    return odontogram.latest.map((entry) => ({ ...entry }));
}

/**
 * Draf odontogram kunjungan dan penyimpanannya: set lengkap lewat PUT, galat 422 dipetakan ke baris draf (indeks = urutan
 * kanonik body), serta status "tidak ada perubahan" bagi pengaju perubahan.
 */
export function useOdontogramDraft({
    visitId,
    odontogram,
    editable,
}: {
    visitId: number;
    odontogram: StaffOdontogram;
    editable: boolean;
}) {
    const [draft, setDraft] = useState(() => initialDraft(odontogram));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [noChanges, setNoChanges] = useState(false);
    const [requestOpen, setRequestOpen] = useState(false);
    const stored = odontogram.entries.map((entry) => ({
        ...entry,
        recorded_on: null,
    }));
    const sorted = sortEntries(draft);

    function clearFeedback() {
        setErrors({});
        setGeneralError(null);
        setNoChanges(false);
    }

    function showErrors(received: Record<string, string>) {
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
            requestAnimationFrame(() => focusToothButton(first.tooth_number));
        }
    }

    return {
        draft,
        errors,
        generalError,
        processing,
        noChanges,
        requestOpen,
        setRequestOpen,
        dirty: editable && !sameEntries(draft, stored),
        startingPoint:
            odontogram.entries.length === 0 && odontogram.latest.length > 0,
        inactive: sorted.filter((entry) =>
            isInactiveCondition(entry, odontogram.conditions),
        ),
        invalidTeeth: sorted
            .filter((entry) => errors[entryTestId('odontogram-entry', entry)])
            .map((entry) => entry.tooth_number),
        /** Ganti seluruh entri satu gigi dengan hasil panel detail (draf saja; simpan lewat tombol tab). */
        replaceTooth: (tooth: number, entries: OdontogramDraftEntry[]) => {
            clearFeedback();
            setDraft([
                ...draft.filter((entry) => entry.tooth_number !== tooth),
                ...entries,
            ]);
        },
        resetToStored: () => setDraft(initialDraft(odontogram)),
        save: () => {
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
        },
        startRequest: () => {
            clearFeedback();

            if (sameEntries(draft, stored)) {
                setNoChanges(true);

                return;
            }

            setRequestOpen(true);
        },
    };
}
