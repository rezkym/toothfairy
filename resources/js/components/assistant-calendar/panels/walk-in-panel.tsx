import { useState } from 'react';
import { toast } from 'sonner';

import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { WalkInAlternatives } from '@/components/assistant-calendar/panels/walk-in-alternatives';
import { WalkInSuccess } from '@/components/assistant-calendar/panels/walk-in-success';
import { BookingChecklist } from '@/components/booking/booking-checklist';
import { SummaryRow } from '@/components/booking/booking-selection';
import { WalkInPatientField } from '@/components/booking/walk-in-patient-field';
import type {
    WalkInNewPatient,
    WalkInPatient,
    WalkInPatientMode,
} from '@/components/booking/walk-in-patient-field';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import type { Errors } from '@/components/form-sheet';
import { formatSessionTime } from '@/components/sessions/session-options';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    firstErrors,
    postJson,
    sessionExpired,
    xsrfToken,
} from '@/lib/json-post';
import { formatLongDate } from '@/lib/format-date';
import { store } from '@/routes/staff/walk-in';
import type {
    CalendarWalkInAlternative,
    CalendarWalkInBooking,
    CalendarWalkInError,
    CalendarWalkInSession,
    CalendarWalkInStored,
} from '@/types/assistant-calendar';

const HTTP_CREATED = 201;
const HTTP_UNPROCESSABLE = 422;
const HTTP_SESSION_EXPIRED = 419;

const EMPTY_NEW_PATIENT: WalkInNewPatient = {
    name: '',
    phone: '',
    account_user_id: null,
    relationship_to_account: 'other',
};

/** Field 422 yang tampil di bawah isian pasien baru; galat lain = alert (pola `staff/walk-in/create`, D-129 butir 2h). */
const NEW_PATIENT_FIELDS = [
    'name',
    'phone',
    'account_user_id',
    'relationship_to_account',
];

type Problem = {
    message: string;
    alternatives: CalendarWalkInAlternative[] | null;
};

/** Body POST sesuai mode (D-128; sama `staff/walk-in/create`): field mode lain dilarang server, jadi tidak dikirim. */
function walkInPayload(
    sessionId: number,
    mode: WalkInPatientMode,
    patient: WalkInPatient | null,
    newPatient: WalkInNewPatient,
) {
    const shared = {
        appointment_session_id: sessionId,
        patient_mode: mode,
        identity_verified: true,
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
            };
        default:
            return {
                ...shared,
                name: newPatient.name,
                phone: newPatient.phone,
            };
    }
}

type WalkInPanelProps = {
    session: CalendarWalkInSession;
    isFirst: boolean;
    familyRelationships: EnumOption[];
    cancellationCutoffMinutes: number;
    onClose: () => void;
    onSessionChange: (session: CalendarWalkInAlternative) => void;
    onChanged: (highlightAppointmentId?: number) => void;
};

/**
 * Panel walk-in (design/04 §19, D-309, R0 W5): ringkasan sesi dari entri (hanya-baca) → pilih pasien
 * (`WalkInPatientField`) → alert masalah (+ sesi alternatif DL-42) → checklist petugas → "Daftarkan pasien". Simpan =
 * `POST staff/walk-in` lewat `postJson`; 201 = ringkasan sukses di panel yang sama + `onChanged(id baru)` (sorot).
 */
export function WalkInPanel(props: WalkInPanelProps) {
    const [booking, setBooking] = useState<CalendarWalkInBooking | null>(null);

    return (
        <>
            <PanelHeader
                title={PANEL_TEXT.walkIn.title}
                isFirst={props.isFirst}
                onClose={props.onClose}
            />
            {booking === null ? (
                <WalkInForm
                    {...props}
                    onBooked={(stored) => {
                        setBooking(stored);
                        props.onChanged(stored.appointment.id);
                    }}
                />
            ) : (
                <WalkInSuccess
                    booking={booking}
                    onRegisterAnother={() => setBooking(null)}
                    onDone={props.onClose}
                />
            )}
        </>
    );
}

function WalkInForm({
    session,
    familyRelationships,
    cancellationCutoffMinutes,
    onSessionChange,
    onBooked,
}: WalkInPanelProps & { onBooked: (booking: CalendarWalkInBooking) => void }) {
    const [mode, setMode] = useState<WalkInPatientMode>('existing');
    const [patient, setPatient] = useState<WalkInPatient | null>(null);
    const [newPatient, setNewPatient] = useState(EMPTY_NEW_PATIENT);
    const [isIdentityVerified, setIdentityVerified] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [problem, setProblem] = useState<Problem | null>(null);
    const [processing, setProcessing] = useState(false);
    const [previousSession, setPreviousSession] = useState(session);

    if (previousSession !== session) {
        setPreviousSession(session);
        setErrors({});
        setProblem(null);
    }

    const patientName =
        mode === 'existing'
            ? (patient?.name ?? null)
            : newPatient.name.trim() || null;
    const isNewPatientComplete =
        newPatient.name.trim() !== '' &&
        (mode === 'family_member'
            ? newPatient.account_user_id !== null
            : newPatient.phone.trim() !== '');
    const disabledReason = disabledReasonOf();

    function disabledReasonOf(): string | null {
        if (mode === 'existing' && patient === null) {
            return PANEL_TEXT.walkIn.pickPatient;
        }

        if (mode !== 'existing' && !isNewPatientComplete) {
            return PANEL_TEXT.walkIn.completeNewPatient;
        }

        return isIdentityVerified ? null : PANEL_TEXT.walkIn.checkIdentity;
    }

    function resetFeedback(): void {
        setErrors({});
        setProblem(null);
    }

    async function submit(): Promise<void> {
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
                walkInPayload(session.id, mode, patient, newPatient),
                token,
            );
            await handleResponse(response);
        } catch {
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
            NEW_PATIENT_FIELDS.includes(key),
        );

        if (!isFieldOnly || payload.alternativeSessions !== undefined) {
            setProblem({
                message:
                    Object.entries(fieldErrors).find(
                        ([key]) => !NEW_PATIENT_FIELDS.includes(key),
                    )?.[1] ?? payload.message,
                alternatives: payload.alternativeSessions ?? null,
            });
        }
    }

    return (
        <>
            <div className="flex-1 space-y-4 overflow-y-auto p-4 md:p-6">
                <dl
                    data-test="walk-in-session"
                    className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-lg bg-muted p-4 text-sm"
                >
                    <SummaryRow label={PANEL_TEXT.walkIn.doctor}>
                        {session.doctor_name}
                    </SummaryRow>
                    <SummaryRow label={PANEL_TEXT.walkIn.branch}>
                        {session.branch_name}
                    </SummaryRow>
                    <SummaryRow label={PANEL_TEXT.walkIn.session}>
                        {formatSessionTime(session)}
                    </SummaryRow>
                    <SummaryRow label={PANEL_TEXT.walkIn.date}>
                        {formatLongDate(
                            session.starts_at,
                            session.branch_timezone,
                        )}
                    </SummaryRow>
                    <SummaryRow label={PANEL_TEXT.walkIn.quota}>
                        {PANEL_TEXT.walkIn.remaining(
                            session.remaining_capacity,
                        )}
                    </SummaryRow>
                </dl>

                <WalkInPatientField
                    selectedPatient={mode === 'existing' ? patient : null}
                    mode={mode}
                    newPatient={newPatient}
                    errors={Object.fromEntries(
                        NEW_PATIENT_FIELDS.map((field) => [
                            field,
                            errors[field],
                        ]),
                    )}
                    familyRelationships={familyRelationships}
                    onSelectPatient={(selected) => {
                        setPatient(selected);
                        setIdentityVerified(false);
                        resetFeedback();
                    }}
                    onChangePatient={() => {
                        setPatient(null);
                        setIdentityVerified(false);
                        resetFeedback();
                    }}
                    onModeChange={(next) => {
                        setMode(next);
                        setNewPatient(EMPTY_NEW_PATIENT);
                        setIdentityVerified(false);
                        resetFeedback();
                    }}
                    onNewPatientChange={(data) => {
                        setNewPatient((current) => ({ ...current, ...data }));
                        setErrors({});
                    }}
                />

                {problem !== null && (
                    <Alert variant="danger">
                        <AlertTitle>{problem.message}</AlertTitle>
                        {problem.alternatives !== null && (
                            <WalkInAlternatives
                                alternatives={problem.alternatives}
                                onSelect={onSessionChange}
                            />
                        )}
                    </Alert>
                )}

                <BookingChecklist
                    variant="staff"
                    patientName={patientName}
                    cutoffMinutes={cancellationCutoffMinutes}
                    identityChecked={isIdentityVerified}
                    onIdentityCheckedChange={setIdentityVerified}
                />
            </div>
            <footer className="grid gap-2 border-t border-border px-4 py-3 md:px-6 md:py-4">
                <Button
                    type="button"
                    className="h-11 w-full"
                    disabled={disabledReason !== null || processing}
                    aria-describedby={
                        disabledReason === null ? undefined : 'walk-in-reason'
                    }
                    onClick={submit}
                >
                    {processing && <Spinner />}
                    {PANEL_TEXT.walkIn.submit}
                </Button>
                {disabledReason !== null && (
                    <p
                        id="walk-in-reason"
                        className="text-sm text-muted-foreground"
                    >
                        {disabledReason}
                    </p>
                )}
            </footer>
        </>
    );
}
