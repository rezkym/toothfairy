import { useState } from 'react';
import { toast } from 'sonner';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { NEW_PATIENT_FIELDS } from '@/components/booking/walk-in-patient-field';
import type { SimilarPatients } from '@/components/booking/similar-patients-dialog';
import type {
    WalkInNewPatient,
    WalkInPatient,
    WalkInPatientMode,
} from '@/components/booking/walk-in-patient-field';
import type { Errors } from '@/components/form-sheet';
import {
    firstErrors,
    postJson,
    sessionExpired,
    xsrfToken,
} from '@/lib/json-post';
import { store } from '@/routes/staff/walk-in';
import type {
    CalendarWalkInAlternative,
    CalendarWalkInBooking,
    CalendarWalkInError,
    CalendarWalkInSession,
    CalendarWalkInStored,
} from '@/types/assistant-calendar';

const HTTP_CREATED = 201;
const HTTP_CONFLICT = 409;
const HTTP_UNPROCESSABLE = 422;
const HTTP_SESSION_EXPIRED = 419;

/** Galat lain selain isian pasien baru = alert (pola `staff/walk-in/create`, D-129 butir 2h). */
function isNewPatientField(field: string): boolean {
    return (NEW_PATIENT_FIELDS as readonly string[]).includes(field);
}

export type WalkInProblem = {
    message: string;
    alternatives: CalendarWalkInAlternative[] | null;
};

/** Body POST sesuai mode (D-128; sama `staff/walk-in/create`): field mode lain dilarang server, jadi tidak dikirim. */
function walkInPayload(
    sessionId: number,
    mode: WalkInPatientMode,
    patient: WalkInPatient | null,
    newPatient: WalkInNewPatient,
    isNewConfirmed: boolean,
) {
    const shared = {
        appointment_session_id: sessionId,
        patient_mode: mode,
        identity_verified: true,
    };
    const identity = {
        nik: newPatient.nik,
        birth_date: newPatient.birth_date,
        ...(isNewConfirmed && { confirm_new_patient: true }),
    };

    switch (mode) {
        case 'existing':
            return { ...shared, patient_id: patient?.id ?? null };
        case 'family_member':
            return {
                ...shared,
                name: newPatient.name,
                account_user_id: newPatient.account_user_id,
                relationship_to_account: newPatient.relationship_to_account,
                ...identity,
            };
        case 'offline':
            return {
                ...shared,
                name: newPatient.name,
                phone: newPatient.phone,
                ...identity,
            };
        default:
            return {
                ...shared,
                name: newPatient.name,
                phone: newPatient.phone,
            };
    }
}

/**
 * Kirim walk-in panel (R1 no. 9; pola `use-wizard-save.ts`): `POST staff/walk-in` lewat `postJson` (domains/08-assistant-calendar/backend.md §1). 201 →
 * `onBooked`; 409 → `similar` (dialog pasien mirip, D-663); 422 → galat field pasien baru + alert masalah (dengan sesi alternatif bila kuota penuh, DL-42); 419 atau
 * XSRF hilang → `sessionExpired()`; galat lain/jaringan → toast error tetap tampil. Sesi entri berganti (alternatif
 * dipilih) → galat dan masalah lama dihapus.
 */
export function useWalkInSubmit({
    session,
    onBooked,
}: {
    session: CalendarWalkInSession;
    onBooked: (booking: CalendarWalkInBooking) => void;
}) {
    const [errors, setErrors] = useState<Errors>({});
    const [problem, setProblem] = useState<WalkInProblem | null>(null);
    const [similar, setSimilar] = useState<SimilarPatients | null>(null);
    const [processing, setProcessing] = useState(false);
    const [previousSession, setPreviousSession] = useState(session);

    if (previousSession !== session) {
        setPreviousSession(session);
        setErrors({});
        setProblem(null);
    }

    function resetFeedback(): void {
        setErrors({});
        setProblem(null);
    }

    async function submit(
        mode: WalkInPatientMode,
        patient: WalkInPatient | null,
        newPatient: WalkInNewPatient,
        isNewConfirmed = false,
    ): Promise<void> {
        const token = xsrfToken();

        if (token === null) {
            sessionExpired();

            return;
        }

        setProcessing(true);
        resetFeedback();

        try {
            const response = await postJson(
                store.url(),
                walkInPayload(
                    session.id,
                    mode,
                    patient,
                    newPatient,
                    isNewConfirmed,
                ),
                token,
            );

            // Dialog pasien mirip tetap terbuka selama penegasan dikirim, lalu tertutup kecuali server menahan lagi.
            if (response.status === HTTP_CONFLICT) {
                setSimilar((await response.json()) as SimilarPatients);

                return;
            }

            setSimilar(null);
            await handleResponse(response);
        } catch {
            setSimilar(null);
            toast.error(PANEL_TEXT.walkIn.submitFailed, { duration: Infinity });
        } finally {
            setProcessing(false);
        }
    }

    async function handleResponse(response: Response): Promise<void> {
        if (response.status === HTTP_SESSION_EXPIRED) {
            sessionExpired();

            return;
        }

        if (response.status === HTTP_CREATED) {
            onBooked(((await response.json()) as CalendarWalkInStored).booking);

            return;
        }

        if (response.status !== HTTP_UNPROCESSABLE) {
            throw new Error(`HTTP ${response.status}`);
        }

        const payload = (await response.json()) as CalendarWalkInError;
        const fieldErrors = firstErrors(
            payload as { errors?: Record<string, string[]> },
        );
        setErrors(fieldErrors);

        const isFieldOnly = Object.keys(fieldErrors).every((key) =>
            isNewPatientField(key),
        );

        if (!isFieldOnly || payload.alternativeSessions !== undefined) {
            setProblem({
                message:
                    Object.entries(fieldErrors).find(
                        ([key]) => !isNewPatientField(key),
                    )?.[1] ?? payload.message,
                alternatives: payload.alternativeSessions ?? null,
            });
        }
    }

    return {
        errors,
        problem,
        similar,
        processing,
        submit,
        resetFeedback,
        clearErrors: () => setErrors({}),
        closeSimilar: () => setSimilar(null),
    };
}
