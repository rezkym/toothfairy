import { Clock, Hash, Stethoscope } from 'lucide-react';
import type { ReactNode } from 'react';

import { AppointmentStatusMenu } from '@/components/assistant-calendar/panels/appointment-status-menu';
import { DetailFooter } from '@/components/assistant-calendar/panels/detail-footer';
import { DetailRail } from '@/components/assistant-calendar/panels/detail-rail';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { StatusConfirmDialog } from '@/components/assistant-calendar/panels/status-confirm-dialog';
import type { PanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { useStatusActions } from '@/components/assistant-calendar/panels/use-status-actions';
import { formatSessionTime } from '@/components/sessions/session-options';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useInitials } from '@/hooks/use-initials';
import { formatLongDate } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import type {
    CalendarAppointmentDetail,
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
};

/**
 * Panel detail pendaftaran (design/04 §17; D-310 butir 2, 5, 6; D-312 U3): dimuat saat dibuka (skeleton `bg-muted`),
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
                    onAccessLost={onAccessLost}
                />
            )}
        </>
    );
}

function DetailContent({
    detail,
    saveSummary,
    onOpenWizard,
    onOpenHistory,
    onDone,
    onAccessLost,
}: {
    detail: CalendarAppointmentDetail;
    saveSummary: string | null;
    onOpenWizard: (step: WizardStep | undefined, opener: HTMLElement) => void;
    onOpenHistory: (opener: HTMLElement) => void;
    onDone: () => void;
    onAccessLost: (message: string) => void;
}) {
    const actions = useStatusActions({
        appointmentId: detail.id,
        onDone,
        onAccessLost,
    });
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
                    processing={actions.processing}
                    onOpenWizard={(opener) => onOpenWizard(undefined, opener)}
                    onComplete={() => actions.select('complete')}
                />
            </div>
            <StatusConfirmDialog
                kind={actions.confirmKind}
                patientName={detail.patient_name}
                processing={actions.processing}
                errors={actions.errors}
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
        <div className="flex items-center gap-3 rounded-2xl border border-border p-4">
            <Avatar className="size-10">
                <AvatarFallback className="bg-muted font-semibold">
                    {getInitials(detail.patient_name)}
                </AvatarFallback>
            </Avatar>
            <div className="min-w-0 flex-1">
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
            {menu}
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

/** Skeleton seukuran isi: kartu pasien, tiga baris info, grid umum (design/04 §17, §10). */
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
