import { useRef, useState } from 'react';

import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { useWalkInSubmit } from '@/components/assistant-calendar/panels/use-walk-in-submit';
import { WalkInAlternatives } from '@/components/assistant-calendar/panels/walk-in-alternatives';
import { WalkInSuccess } from '@/components/assistant-calendar/panels/walk-in-success';
import { BookingChecklist } from '@/components/booking/booking-checklist';
import { SummaryRow } from '@/components/booking/booking-selection';
import { SimilarPatientsDialog } from '@/components/booking/similar-patients-dialog';
import {
    EMPTY_NEW_PATIENT,
    NEW_PATIENT_FIELDS,
    WalkInPatientField,
} from '@/components/booking/walk-in-patient-field';
import type {
    WalkInPatient,
    WalkInPatientMode,
} from '@/components/booking/walk-in-patient-field';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import { formatSessionTime } from '@/components/sessions/session-options';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatLongDate } from '@/lib/format-date';
import type {
    CalendarWalkInAlternative,
    CalendarWalkInBooking,
    CalendarWalkInSession,
} from '@/types/assistant-calendar';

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
 * Panel walk-in (domains/08-assistant-calendar/ui-panels.md §3.13, D-309, R0 W5): ringkasan sesi dari entri (hanya-baca) → pilih pasien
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
    const submission = useWalkInSubmit({ session, onBooked });
    const { errors, problem, processing, resetFeedback } = submission;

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
    const submitRef = useRef<HTMLButtonElement>(null);
    const reasonRef = useRef<HTMLParagraphElement>(null);

    function disabledReasonOf(): string | null {
        if (mode === 'existing' && patient === null) {
            return PANEL_TEXT.walkIn.pickPatient;
        }

        if (mode !== 'existing' && !isNewPatientComplete) {
            return PANEL_TEXT.walkIn.completeNewPatient;
        }

        return isIdentityVerified ? null : PANEL_TEXT.walkIn.checkIdentity;
    }

    /** "Pakai data ini": kandidat menjadi pasien terpilih lewat jalur pasien lama; petugas mengecek identitas lalu menyimpan. */
    function selectSimilar(candidate: WalkInPatient): void {
        setMode('existing');
        setPatient(candidate);
        setNewPatient(EMPTY_NEW_PATIENT);
        setIdentityVerified(false);
        resetFeedback();
        submission.closeSimilar();
    }

    function clearNik(): void {
        setNewPatient((current) => ({ ...current, nik: '' }));
        submission.closeSimilar();
    }

    /** Dialog dibuka jawaban server, bukan pemicu Radix: fokus kembali ke tombol kirim, atau ke alasannya bila nonaktif. */
    function focusSubmit(event: Event): void {
        event.preventDefault();
        (reasonRef.current ?? submitRef.current)?.focus();
    }

    return (
        <>
            <div className="flex-1 space-y-4 overflow-y-auto p-4 md:p-6">
                <dl
                    data-test="walk-in-session"
                    className="grid grid-cols-(--calendar-label-value-columns) gap-x-4 gap-y-2 rounded-lg bg-muted p-4 text-sm"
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
                        submission.clearErrors();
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
                    ref={submitRef}
                    type="button"
                    className="h-11 w-full"
                    disabled={disabledReason !== null || processing}
                    aria-describedby={
                        disabledReason === null ? undefined : 'walk-in-reason'
                    }
                    onClick={() => submission.submit(mode, patient, newPatient)}
                >
                    {processing && <Spinner />}
                    {PANEL_TEXT.walkIn.submit}
                </Button>
                {disabledReason !== null && (
                    <p
                        ref={reasonRef}
                        id="walk-in-reason"
                        tabIndex={-1}
                        className="text-sm text-muted-foreground"
                    >
                        {disabledReason}
                    </p>
                )}
            </footer>

            <SimilarPatientsDialog
                similar={submission.similar}
                processing={processing}
                onClose={submission.closeSimilar}
                onUsePatient={selectSimilar}
                onConfirmNew={() =>
                    submission.submit(mode, patient, newPatient, true)
                }
                onClearNik={clearNik}
                onCloseAutoFocus={focusSubmit}
            />
        </>
    );
}
