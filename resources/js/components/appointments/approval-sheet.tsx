import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    canApprove,
    eventStatusText,
} from '@/components/appointments/approval-options';
import type { Approval } from '@/components/appointments/approval-options';
import { RemainingCapacity } from '@/components/appointments/remaining-capacity';
import { CONTROL_SIZE } from '@/components/form-sheet';
import {
    appointmentStatusTone,
    formatSessionDate,
    formatSessionTime,
    SESSION_STATE_TONE,
} from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useIsPhone } from '@/hooks/use-is-phone';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { show } from '@/routes/staff/appointments';

/** Pemicu "Tolak" di halaman biasa: outline bertuliskan merah (design/04 §1). */
export const REJECT_TRIGGER =
    'text-danger-foreground hover:text-danger-foreground';

function Section({
    title,
    testId,
    children,
}: {
    title: string;
    testId: string;
    children: ReactNode;
}) {
    return (
        <section data-test={testId} className="grid gap-2">
            <h3 className="text-base font-semibold">{title}</h3>
            {children}
        </section>
    );
}

/** Baris label–nilai: label abu kiri, nilai kanan (pola key-value MP4 detik 6–12). */
function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-b border-rule py-2 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-right break-words">{children}</dd>
        </div>
    );
}

/** D-246: permintaan tetap menunggu dan kuota sesi tujuan tetap terpakai sampai petugas memutuskan. */
const ORIGINAL_ENDED_EXPLANATION =
    'Permintaan ubah jadwal ini tetap menunggu keputusan Anda. Kuota sesi ini masih terpakai sampai Anda menyetujui atau menolaknya.';

/**
 * Sheet detail cepat pendaftaran (design/04 §8.2, design/06 §4, D-122 butir 7–8): pasien, sesi, sisa kuota, riwayat
 * dari data baris (tanpa GET tambahan, D-121). Footer "Setujui" (utama; nonaktif + alasan bila sesi tidak Open/sudah
 * selesai) dan "Tolak" (outline merah → dialog). Tautan "Lihat detail" di header → `staff/appointments/show` (D-142 butir 6).
 */
export function ApprovalSheet({
    approval,
    open,
    error,
    processing,
    onOpenChange,
    onCloseAutoFocus,
    onApprove,
    onReject,
}: {
    approval: Approval | null;
    open: boolean;
    error: string | null;
    processing: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    onApprove: () => void;
    onReject: () => void;
}) {
    const isPhone = useIsPhone();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                data-test="approval-sheet"
                side={isPhone ? 'bottom' : 'right'}
                onCloseAutoFocus={onCloseAutoFocus}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                {approval !== null && (
                    <ApprovalSheetBody
                        approval={approval}
                        error={error}
                        processing={processing}
                        onApprove={onApprove}
                        onReject={onReject}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}

function ApprovalSheetBody({
    approval,
    error,
    processing,
    onApprove,
    onReject,
}: {
    approval: Approval;
    error: string | null;
    processing: boolean;
    onApprove: () => void;
    onReject: () => void;
}) {
    const { session, patient } = approval;
    const zone = session.branch_timezone;
    const approvable = canApprove(session);

    return (
        <>
            <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                <SheetTitle className="text-xl font-semibold break-words">
                    {patient.name}
                </SheetTitle>
                <SheetDescription className="tabular-nums">
                    {`${approval.reference_number} · Diajukan ${formatDateTimeWithZone(approval.created_at, zone)}`}
                </SheetDescription>
                <div className="flex flex-wrap items-center gap-x-4">
                    <Badge tone={appointmentStatusTone(approval.status)}>
                        {approval.status_label}
                    </Badge>
                    {/* Detail lengkap + riwayat + batalkan (MT-T4.6-03, D-142 butir 6). */}
                    <Button
                        asChild
                        variant="link"
                        className={`${CONTROL_SIZE} px-0`}
                    >
                        <Link
                            href={show(approval.id)}
                            data-test="approval-sheet-detail-link"
                        >
                            Lihat detail
                        </Link>
                    </Button>
                </div>
            </SheetHeader>

            <div className="grid min-h-0 flex-1 content-start gap-6 overflow-y-auto px-4 pb-4 md:px-6 md:pb-6">
                {error !== null && (
                    <Alert variant="danger" data-test="approval-error">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                {approval.original_ended !== null && (
                    <Alert
                        variant="warning"
                        role="note"
                        data-test="approval-sheet-original-ended"
                    >
                        <AlertTitle>{approval.original_ended.note}</AlertTitle>
                        <AlertDescription>
                            {ORIGINAL_ENDED_EXPLANATION}
                        </AlertDescription>
                    </Alert>
                )}

                <Section title="Pasien" testId="approval-sheet-patient">
                    <dl>
                        <Field label="No. RM">
                            <span className="tabular-nums">
                                {patient.medical_record_number}
                            </span>
                        </Field>
                        <Field label="Sumber">{approval.source_label}</Field>
                    </dl>
                </Section>

                <Section title="Sesi" testId="approval-sheet-session">
                    <dl>
                        <Field label="Dokter">{session.doctor_name}</Field>
                        <Field label="Cabang">{session.branch_name}</Field>
                        <Field label="Tanggal">
                            <span className="tabular-nums">
                                {formatSessionDate(session.starts_at, zone)}
                            </span>
                        </Field>
                        <Field label="Jam">
                            <span className="tabular-nums">
                                {formatSessionTime(session)}
                            </span>
                        </Field>
                        <Field label="Status">
                            <Badge
                                tone={
                                    SESSION_STATE_TONE[session.state] ??
                                    'neutral'
                                }
                            >
                                {session.state_label}
                            </Badge>
                        </Field>
                    </dl>
                </Section>

                <Section title="Sisa kuota" testId="approval-sheet-capacity">
                    <div className="flex justify-start">
                        <RemainingCapacity
                            remaining={session.remaining_capacity}
                            capacity={session.capacity}
                        />
                    </div>
                </Section>

                <Section title="Riwayat" testId="approval-sheet-history">
                    {approval.events.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada riwayat.
                        </p>
                    ) : (
                        <ul>
                            {approval.events.map((event) => {
                                const statusText = eventStatusText(event);

                                return (
                                    <li
                                        key={event.id}
                                        className="flex items-start justify-between gap-4 border-b border-rule py-2 text-sm"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {event.event_type_label}
                                            </p>
                                            {statusText !== null && (
                                                <p className="text-muted-foreground">
                                                    {statusText}
                                                </p>
                                            )}
                                            {event.reason !== null && (
                                                <p className="break-words text-muted-foreground">
                                                    {event.reason}
                                                </p>
                                            )}
                                        </div>
                                        <time
                                            dateTime={event.occurred_at}
                                            className="shrink-0 text-right text-muted-foreground tabular-nums"
                                        >
                                            {formatDateTimeWithZone(
                                                event.occurred_at,
                                                zone,
                                            )}
                                        </time>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Section>
            </div>

            <SheetFooter className="mt-0 border-t border-border p-4 md:p-6">
                {!approvable && (
                    <p
                        data-test="sheet-approve-hint"
                        className="text-sm text-muted-foreground"
                    >
                        Sesi sudah ditutup atau selesai. Pendaftaran ini hanya
                        dapat ditolak.
                    </p>
                )}
                <div className="flex flex-col gap-2 md:flex-row-reverse md:justify-start">
                    <Button
                        type="button"
                        disabled={!approvable || processing}
                        data-test="sheet-approve-button"
                        className={CONTROL_SIZE}
                        onClick={onApprove}
                    >
                        {processing && <Spinner />}
                        Setujui
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="sheet-reject-button"
                        className={`${CONTROL_SIZE} ${REJECT_TRIGGER}`}
                        onClick={onReject}
                    >
                        Tolak
                    </Button>
                </div>
            </SheetFooter>
        </>
    );
}
