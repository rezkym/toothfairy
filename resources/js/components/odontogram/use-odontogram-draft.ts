import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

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
import type { SaveQueue } from '@/components/odontogram/save-queue';
import { savedVersion, UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';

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
 * Draf odontogram kunjungan dan penyimpanannya: set lengkap lewat PUT di antrean panel, galat 422 dipetakan ke baris
 * yang benar-benar dikirim (indeks = urutan kanonik body), tolakan versi (D-985), serta status "tidak ada perubahan" bagi
 * pengaju perubahan.
 */
export function useOdontogramDraft({
    visitId,
    odontogram,
    editable,
    queue,
}: {
    visitId: number;
    odontogram: StaffOdontogram;
    editable: boolean;
    queue: SaveQueue;
}) {
    const [draft, setDraft] = useState(() => initialDraft(odontogram));
    const latest = useRef(draft);
    // Versi yang dipegang layar (domains/06-clinical-records/spec.md §4.18): tidak pernah dibaca ulang dari props.
    const version = useRef(odontogram.version);
    const [versionProblem, setVersionProblem] = useState<string | null>(null);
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

    function changeDraft(next: OdontogramDraftEntry[]) {
        latest.current = next;
        setDraft(next);
    }

    function showErrors(
        received: Record<string, string>,
        sent: OdontogramDraftEntry[],
    ) {
        if (received.base_version) {
            setVersionProblem(received.base_version);

            return;
        }

        const rows: Record<string, string> = {};

        for (const [key, message] of Object.entries(received)) {
            const entry = sent[Number(ERROR_KEY.exec(key)?.[1] ?? -1)];

            if (entry !== undefined) {
                rows[entryTestId('odontogram-entry', entry)] ??= message;
            }
        }

        setErrors(rows);
        setGeneralError(Object.values(received)[0] ?? null);
        const first = sent.find(
            (entry) => rows[entryTestId('odontogram-entry', entry)],
        );

        if (first !== undefined) {
            requestAnimationFrame(() => focusToothButton(first.tooth_number));
        }
    }

    /** Terima jawaban sukses; false bila versinya tidak ikut datang, sehingga simpanannya belum pasti. */
    function accept(page: Page): boolean {
        const saved = savedVersion(page, {
            kind: 'odontogram',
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

    /** Berangkat dari antrean: isi dan versi dibaca di sini, bukan saat tombol diklik. */
    function send(done: (succeeded: boolean) => void, waited: boolean) {
        const sent = sortEntries(latest.current);
        let succeeded = false;

        router.put(
            OdontogramController.update.url(visitId),
            { base_version: version.current, entries: toPayload(sent) },
            {
                preserveScroll: true,
                // Kiriman yang sempat menunggu tidak boleh memutus halaman yang sedang dibuka pengguna.
                async: waited,
                onSuccess: (page) => {
                    succeeded = accept(page);
                },
                onError: (received) => showErrors(received, sent),
                onFinish: () => {
                    setProcessing(false);
                    done(succeeded);
                },
            },
        );
    }

    return {
        draft,
        errors,
        versionProblem,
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
            changeDraft([
                ...draft.filter((entry) => entry.tooth_number !== tooth),
                ...entries,
            ]);
        },
        resetToStored: () => changeDraft(initialDraft(odontogram)),
        save: () => {
            setProcessing(true);
            clearFeedback();
            setVersionProblem(null);
            queue.add('odontogram', send);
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
