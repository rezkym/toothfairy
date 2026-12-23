import {
    CalendarClock,
    Clock,
    ClockAlert,
    Hash,
    Stethoscope,
    TimerOff,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';

import { AppointmentStatusMenu } from '@/components/assistant-calendar/panels/appointment-status-menu';
import { DetailFooter } from '@/components/assistant-calendar/panels/detail-footer';
import { DetailRail } from '@/components/assistant-calendar/panels/detail-rail';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { StatusConfirmDialog } from '@/components/assistant-calendar/panels/status-confirm-dialog';
import type { PanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { useApproveAppointment } from '@/components/assistant-calendar/panels/use-approve-appointment';
import { useStatusActions } from '@/components/assistant-calendar/panels/use-status-actions';
import { RejectDialog } from '@/components/appointments/reject-dialog';
import {
    formatSessionTime,
    pastPracticeHoursText,
} from '@/components/sessions/session-options';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useInitials } from '@/hooks/use-initials';
import { formatLongDate, formatShortDateInZone } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import type {
    CalendarAppointmentDetail,
    CalendarRescheduleFrom,
    WizardStep,
} from '@/types/assistant-calendar';

const FILES_STEP: WizardStep = 3;

type AppointmentDetailPanelProps = {
    detail: PanelJson<CalendarAppointmentDetail>;
    isFirst: boolean;
    saveSummary: string | null;
    onClose: () => void;
    onOpenWizard: (step: WizardStep | undefined, opener: HTMLElement) => void;
    onOpenHistory: (opener: HTMLElement) => void;
    onChanged: () => void;
    onAccessLost: (message: string) => void;
    /** Polling kalender dijeda selama dialog Tolak terbuka (R2-REVIEW R4). */
    onSavingChange: (saving: boolean) => void;
    /** "Pindahkan…" (D-316 (6)); tidak ada = tombol tidak dirender. */
    onMoveRequest?: (appointmentId: number, opener: HTMLElement) => void;
};

/**
 * Panel detail pendaftaran (domains/08-assistant-calendar/ui.md §2.9, domains/08-assistant-calendar/ui-panels.md §3.10; D-310 butir 2, 5, 6; D-312 U3): dimuat saat dibuka (skeleton `bg-muted`),
 * rel ikon kiri, header (No. Referensi + `source_label`), kartu pasien + dropdown Status, baris info Sesi · No. antrean ·
 * Dokter & cabang, alasan, ringkasan simpan wizard, informasi umum whitelist, dan kaki panel.
 */
export function AppointmentDetailPanel({
    detail,
    isFirst,
    saveSummary,
    onClose,
    onOpenWizard,
    onOpenHistory,
    onChanged,
    onAccessLost,
    onSavingChange,
    onMoveRequest,
}: AppointmentDetailPanelProps) {
    return (
        <>
            <PanelHeader
                title={PANEL_TEXT.detail.title}
                isFirst={isFirst}
                onClose={onClose}
            >
                {detail.data !== null && (
                    <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span className="text-xs text-muted-foreground">
                            {PANEL_TEXT.detail.referenceLabel}
                        </span>
                        <span className="font-semibold tabular-nums">
                            {detail.data.reference_number}
                        </span>
                        <span aria-hidden>·</span>
                        <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium">
                            {detail.data.source_label}
                        </span>
                        {detail.data.reschedule_from != null && (
                            <span className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground">
                                <CalendarClock
                                    aria-hidden
                                    className="size-3.5"
                                />
                                {PANEL_TEXT.detail.rescheduleRequest}
                            </span>
                        )}
                    </p>
                )}
            </PanelHeader>
            {detail.status === 'error' && (
                <div className="p-4 md:p-6">
                    <Alert variant="danger">
                        <AlertDescription className="flex flex-wrap items-center gap-2">
                            {PANEL_TEXT.detail.loadFailed}
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={detail.reload}
                            >
                                {PANEL_TEXT.retry}
                            </Button>
                        </AlertDescription>
                    </Alert>
                </div>
            )}
            {detail.status === 'loading' && <DetailSkeleton />}
            {detail.status === 'ready' && detail.data !== null && (
                <DetailContent
                    detail={detail.data}
                    saveSummary={saveSummary}
                    onOpenWizard={onOpenWizard}
                    onOpenHistory={onOpenHistory}
                    onDone={() => {
                        detail.reload();
                        onChanged();
                    }}
                    onSavingChange={onSavingChange}
                    onAccessLost={onAccessLost}
                    onMoveRequest={onMoveRequest}
                />
            )}
        </>
    );
}

/** Judul panel detail: tujuan fokus bila tombol pemicu dialog sudah hilang. */
function panelHeading(): HTMLElement | null {
    return document.querySelector<HTMLElement>(
        '[data-test="calendar-panel-detail"] h2',
    );
}

function DetailContent({
    detail,
    saveSummary,
    onOpenWizard,
    onOpenHistory,
    onDone,
    onSavingChange,
    onAccessLost,
    onMoveRequest,
}: {
    detail: CalendarAppointmentDetail;
    saveSummary: string | null;
    onOpenWizard: (step: WizardStep | undefined, opener: HTMLElement) => void;
    onOpenHistory: (opener: HTMLElement) => void;
    onDone: () => void;
    onSavingChange: (saving: boolean) => void;
    onAccessLost: (message: string) => void;
    onMoveRequest?: (appointmentId: number, opener: HTMLElement) => void;
}) {
    const actions = useStatusActions({
        appointmentId: detail.id,
        onDone,
        onAccessLost,
    });
    // Setujui bersama kotak kalender dan panel daftar sesi (R2-REVIEW R5); 403/404 menutup tumpukan.
    // Dialog setujui (D-847): polling kalender dijeda selama dialog terbuka atau menyimpan.
    const approval = useApproveAppointment({
        onDone,
        onAccessLost,
        onDialogOpenChange: onSavingChange,
        fallbackFocus: panelHeading,
    });
    const [rejectOpener, setRejectOpener] = useState<HTMLElement | null>(null);
    // Dibaca saat dialog sudah tertutup (state `rejectOpener` sudah null).
    const rejectOpenerRef = useRef<HTMLElement | null>(null);

    /** Dialog Tolak dibuka/ditutup: polling kalender dijeda selama terbuka (domains/08-assistant-calendar/ui.md §5 D-316 (7); R2-REVIEW R4). */
    function setRejecting(opener: HTMLElement | null): void {
        if (opener !== null) {
            rejectOpenerRef.current = opener;
        }

        setRejectOpener(opener);
        onSavingChange(opener !== null);
    }

    const panelError =
        actions.confirmKind === null ? Object.values(actions.errors)[0] : null;

    return (
        <div className="flex min-h-0 flex-1 flex-col md:flex-row">
            <DetailRail
                patientUrl={detail.patient_url}
                filesDisabledReason={
                    detail.wizard.active ? null : detail.wizard.reason
                }
                onOpenHistory={onOpenHistory}
                onOpenFiles={(opener) => onOpenWizard(FILES_STEP, opener)}
            />
            <div className="flex min-h-0 min-w-0 flex-1 flex-col">
                <div className="flex-1 space-y-4 overflow-y-auto p-4 md:p-6">
                    <PatientCard
                        detail={detail}
                        menu={
                            <AppointmentStatusMenu
                                status={detail.status}
                                statusLabel={detail.status_label}
                                actions={detail.actions}
                                disabled={actions.processing}
                                onSelect={actions.select}
                            />
                        }
                    />
                    {panelError && (
                        <Alert variant="danger">
                            <AlertDescription>{panelError}</AlertDescription>
                        </Alert>
                    )}
                    <InfoRows detail={detail} />
                    {detail.reschedule_from != null && (
                        <RescheduleFrom origin={detail.reschedule_from} />
                    )}
                    <Reasons detail={detail} />
                    {saveSummary !== null && saveSummary !== '' && (
                        <Alert variant="info" data-test="save-summary">
                            <AlertDescription>{saveSummary}</AlertDescription>
                        </Alert>
                    )}
                    <GeneralInfo detail={detail} />
                </div>
                <DetailFooter
                    detail={detail}
                    processing={
                        actions.processing || approval.approvingId !== null
                    }
                    onOpenWizard={(opener) => onOpenWizard(undefined, opener)}
                    onComplete={() => actions.select('complete')}
                    onApprove={(trigger) =>
                        approval.request(
                            { id: detail.id, patientName: detail.patient_name },
                            trigger,
                        )
                    }
                    onReject={setRejecting}
                    onMoveRequest={
                        onMoveRequest === undefined
                            ? undefined
                            : (opener) => onMoveRequest(detail.id, opener)
                    }
                />
            </div>
            <RejectDialog
                target={{ id: detail.id, patientName: detail.patient_name }}
                open={rejectOpener !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRejecting(null);
                    }
                }}
                onRejected={onDone}
                onCloseAutoFocus={(event) => {
                    // Fokus kembali ke "Tolak"; bila tombol itu hilang (sudah ditolak), ke judul panel.
                    event.preventDefault();
                    const opener = rejectOpenerRef.current;
                    const target =
                        opener !== null && opener.isConnected
                            ? opener
                            : panelHeading();
                    target?.focus();
                }}
            />
            {approval.dialog}
            <StatusConfirmDialog
                appointmentId={detail.id}
                kind={actions.confirmKind}
                patientName={detail.patient_name}
                processing={actions.processing}
                errors={actions.errors}
                fullSessionMessage={actions.fullSessionMessage}
                noShowNotice={detail.no_show_notice}
                onConfirm={actions.confirm}
                onCancel={actions.dismissConfirm}
            />
        </div>
    );
}

function PatientCard({
    detail,
    menu,
}: {
    detail: CalendarAppointmentDetail;
    menu: ReactNode;
}) {
    const getInitials = useInitials();

    return (
        // Saat sempit (< sm, V5 B7) badge status turun ke baris sendiri agar nama dan No. RM tidak pecah per huruf.
        <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-border p-4">
            <Avatar className="size-10">
                <AvatarFallback className="bg-muted font-semibold">
                    {getInitials(detail.patient_name)}
                </AvatarFallback>
            </Avatar>
            <div
                data-test="patient-card-identity"
                className="min-w-0 flex-1 basis-40"
            >
                <p className="text-xs text-muted-foreground">
                    {PANEL_TEXT.detail.patientNameLabel}
                </p>
                <p className="font-semibold break-words">
                    {detail.patient_name}
                </p>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {detail.medical_record_number}
                </p>
            </div>
            <div
                data-test="patient-card-status"
                className="basis-full sm:basis-auto"
            >
                {menu}
            </div>
        </div>
    );
}

function InfoRows({ detail }: { detail: CalendarAppointmentDetail }) {
    const zone = detail.branch_timezone;

    return (
        <dl className="grid gap-3 sm:grid-cols-2">
            <InfoBox
                icon={<Clock aria-hidden className="size-5" />}
                label={PANEL_TEXT.detail.sessionLabel}
            >
                {formatSessionTime(detail)}
                <span className="block text-sm font-normal text-muted-foreground">
                    {formatLongDate(detail.starts_at, zone)}
                </span>
                {detail.session_delay_minutes !== null && (
                    <span
                        data-test="appointment-detail-session-delay"
                        className="mt-1 flex items-start gap-1.5 text-sm font-medium text-warning-foreground"
                    >
                        <ClockAlert
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {PANEL_TEXT.detail.sessionDelay(
                            detail.session_delay_minutes,
                        )}
                    </span>
                )}
                {/* D-784: tanda mengikuti sesinya, jadi tampil juga pada pendaftaran Menunggu Persetujuan; kalimat satu sumber dengan Antrean. */}
                {detail.session_past_hours_unserved_count !== null && (
                    <span
                        data-test="appointment-detail-session-past-hours"
                        className="mt-1 flex items-start gap-1.5 text-sm font-medium text-warning-foreground"
                    >
                        <TimerOff
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {pastPracticeHoursText(
                            detail.session_past_hours_unserved_count,
                        )}
                    </span>
                )}
            </InfoBox>
            <InfoBox
                icon={<Hash aria-hidden className="size-5" />}
                label={PANEL_TEXT.detail.queueLabel}
            >
                {detail.queue_number === null
                    ? '—'
                    : `No. ${detail.queue_number}`}
            </InfoBox>
            <InfoBox
                icon={<Stethoscope aria-hidden className="size-5" />}
                label={PANEL_TEXT.detail.doctorBranchLabel}
                className="sm:col-span-2"
            >
                {`${detail.doctor_name} · ${detail.branch_name}`}
            </InfoBox>
        </dl>
    );
}

/**
 * Jadwal lama permintaan pindah jadwal pasien (D-323, domains/08-assistant-calendar/ui-panels.md §3.10): sumur `--muted` dengan kotak ikon `CalendarClock`;
 * `note` server ditampilkan apa adanya dan tidak dirender bila null.
 */
function RescheduleFrom({ origin }: { origin: CalendarRescheduleFrom }) {
    const zone = origin.branch_timezone;

    return (
        <section
            data-test="reschedule-from"
            aria-labelledby="detail-reschedule-from"
            className="flex items-start gap-3 rounded-lg bg-muted p-4"
        >
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-card text-foreground">
                <CalendarClock aria-hidden className="size-5" />
            </span>
            <div className="min-w-0 space-y-1 text-sm">
                <h3 id="detail-reschedule-from" className="font-semibold">
                    {PANEL_TEXT.detail.rescheduleFromTitle}
                </h3>
                <p className="tabular-nums">
                    {`${formatSessionTime(origin)} · ${formatShortDateInZone(origin.starts_at, zone)}`}
                </p>
                <p>{`${origin.doctor_name} · ${origin.branch_name}`}</p>
                <p className="tabular-nums">
                    {`${origin.reference_number} · ${origin.status_label}`}
                </p>
                {origin.note !== null && (
                    <p className="text-muted-foreground">{origin.note}</p>
                )}
            </div>
        </section>
    );
}

function InfoBox({
    icon,
    label,
    className,
    children,
}: {
    icon: ReactNode;
    label: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('flex min-w-0 items-start gap-3', className)}>
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                {icon}
            </span>
            <div className="min-w-0">
                <dt className="text-xs text-muted-foreground">{label}</dt>
                <dd className="text-sm font-semibold break-words tabular-nums">
                    {children}
                </dd>
            </div>
        </div>
    );
}

function Reasons({ detail }: { detail: CalendarAppointmentDetail }) {
    return (
        <>
            {detail.rejection_reason !== null && (
                <Alert variant="danger">
                    <AlertDescription>
                        {detail.rejection_reason}
                    </AlertDescription>
                </Alert>
            )}
            {detail.cancellation_reason !== null && (
                <Alert variant="info">
                    <AlertDescription>
                        {detail.cancellation_reason}
                    </AlertDescription>
                </Alert>
            )}
        </>
    );
}

function GeneralInfo({ detail }: { detail: CalendarAppointmentDetail }) {
    const rows: [string, string][] = [
        [PANEL_TEXT.detail.fullName, detail.patient_name],
        [PANEL_TEXT.detail.medicalRecordNumber, detail.medical_record_number],
        [PANEL_TEXT.detail.branch, detail.branch_name],
        [PANEL_TEXT.detail.doctor, detail.doctor_name],
        [PANEL_TEXT.detail.source, detail.source_label],
        [PANEL_TEXT.detail.status, detail.status_label],
    ];

    return (
        <section aria-labelledby="detail-general-info" className="space-y-3">
            <h3 id="detail-general-info" className="font-semibold">
                {PANEL_TEXT.detail.generalInfo}
            </h3>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-3">
                {rows.map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-sm break-words">{value}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

/** Skeleton seukuran isi: kartu pasien, tiga baris info, grid umum (domains/08-assistant-calendar/ui-panels.md §3.10, design/04-components/05-overlays-feedback.md §8). */
function DetailSkeleton() {
    return (
        <div
            data-test="appointment-detail-loading"
            aria-busy="true"
            className="flex-1 space-y-4 p-4 md:p-6"
        >
            <span className="sr-only">{PANEL_TEXT.detail.loading}</span>
            <Skeleton className="h-20 rounded-2xl bg-muted" />
            <div className="grid gap-3 sm:grid-cols-2">
                <Skeleton className="h-10 bg-muted" />
                <Skeleton className="h-10 bg-muted" />
                <Skeleton className="h-10 bg-muted sm:col-span-2" />
            </div>
            <Skeleton className="h-32 bg-muted" />
        </div>
    );
}
