import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

import { REJECT_TRIGGER } from '@/components/appointments/approval-sheet';
import { ChangeRequestComparison } from '@/components/change-requests/change-request-comparison';
import { CHANGE_REQUEST_STATUS_TONE } from '@/components/change-requests/change-request-options';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { show } from '@/routes/staff/visits';

/** Baris label–nilai: label abu kiri, nilai kanan (pola delegation-request-sheet D-174). */
function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-b border-rule py-2 text-sm">
            <dt className="shrink-0 text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-right break-words">{children}</dd>
        </div>
    );
}

function ChangeRequestSheetBody({
    changeRequest,
    error,
    processing,
    onApprove,
    onReject,
}: {
    changeRequest: ChangeRequest;
    error: string | null;
    processing: boolean;
    onApprove: () => void;
    onReject: () => void;
}) {
    const zone = changeRequest.branch_timezone;
    const canDecide = changeRequest.can.approve || changeRequest.can.reject;

    return (
        <>
            <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                <SheetTitle className="text-xl font-semibold break-words">
                    {changeRequest.patient_name}
                </SheetTitle>
                <SheetDescription className="break-words">
                    {`Permintaan perubahan catatan medis · ${changeRequest.branch_name}`}
                </SheetDescription>
                <div>
                    <Badge
                        tone={CHANGE_REQUEST_STATUS_TONE[changeRequest.status]}
                    >
                        {changeRequest.status_label}
                    </Badge>
                </div>
            </SheetHeader>

            <div className="grid min-h-0 flex-1 content-start gap-6 overflow-y-auto px-4 pb-4 md:px-6 md:pb-6">
                {error !== null && (
                    <Alert variant="danger" data-test="change-request-error">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                <dl>
                    <Field label="No. RM">
                        <span className="tabular-nums">
                            {changeRequest.medical_record_number}
                        </span>
                    </Field>
                    <Field label="Dokter">{changeRequest.doctor_name}</Field>
                    <Field label="Cabang">{changeRequest.branch_name}</Field>
                    <Field label="Pengaju">
                        {changeRequest.requested_by_name}
                    </Field>
                    <Field label="Diajukan">
                        <span className="tabular-nums">
                            {formatDateTimeWithZone(
                                changeRequest.created_at,
                                zone,
                            )}
                        </span>
                    </Field>
                    {changeRequest.reviewed_at !== null && (
                        <Field label="Diputuskan">
                            <span className="tabular-nums">
                                {formatDateTimeWithZone(
                                    changeRequest.reviewed_at,
                                    zone,
                                )}
                            </span>
                        </Field>
                    )}
                </dl>

                <section className="grid gap-3">
                    <h3 className="text-base font-semibold">Perbandingan</h3>
                    <ChangeRequestComparison changeRequest={changeRequest} />
                </section>

                <section className="grid gap-2">
                    <h3 className="text-base font-semibold">Alasan</h3>
                    <p
                        data-test="change-request-sheet-reason"
                        className="text-sm break-words whitespace-pre-wrap"
                    >
                        {changeRequest.reason}
                    </p>
                </section>

                {changeRequest.review_note !== null && (
                    <section className="grid gap-2">
                        <h3 className="text-base font-semibold">
                            Catatan penolakan
                        </h3>
                        <p
                            data-test="change-request-sheet-review-note"
                            className="text-sm break-words whitespace-pre-wrap"
                        >
                            {changeRequest.review_note}
                        </p>
                    </section>
                )}

                <div>
                    <Button
                        asChild
                        variant="outline"
                        className={`${CONTROL_SIZE} w-full md:w-auto`}
                    >
                        <Link
                            href={show(changeRequest.visit_id)}
                            data-test="open-visit-link"
                        >
                            Buka kunjungan
                        </Link>
                    </Button>
                </div>
            </div>

            {canDecide && (
                <SheetFooter className="mt-0 border-t border-border p-4 md:p-6">
                    <div className="flex flex-col gap-2 md:flex-row-reverse md:justify-start">
                        {changeRequest.can.approve && (
                            <Button
                                type="button"
                                disabled={processing}
                                data-test="approve-change-request-button"
                                className={CONTROL_SIZE}
                                onClick={onApprove}
                            >
                                {processing && <Spinner />}
                                Setujui
                            </Button>
                        )}
                        {changeRequest.can.reject && (
                            <Button
                                type="button"
                                variant="outline"
                                data-test="reject-change-request-button"
                                className={`${CONTROL_SIZE} ${REJECT_TRIGGER}`}
                                onClick={onReject}
                            >
                                Tolak
                            </Button>
                        )}
                    </div>
                </SheetFooter>
            )}
        </>
    );
}

/**
 * Sheet detail permintaan perubahan (design/06 §4, design/04 §8.2, teks D-177 b/c): judul pasien, deskripsi cabang, badge
 * status; baris No. RM/Dokter/Cabang/Pengaju/Diajukan/Diputuskan, perbandingan Sebelum/Sesudah, alasan, catatan penolakan
 * (asisten melihat alasan penolakan), tautan "Buka kunjungan" (Wayfinder `staff.visits.show(visit_id)`, D-176). Footer
 * "Setujui" (utama) + "Tolak" (outline merah → dialog) hanya bila `can.approve/reject`. 422 = alert danger (design/04 §9.4).
 */
export function ChangeRequestSheet({
    changeRequest,
    open,
    error,
    processing,
    onOpenChange,
    onCloseAutoFocus,
    onApprove,
    onReject,
}: {
    changeRequest: ChangeRequest | null;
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
                data-test="change-request-sheet"
                side={isPhone ? 'bottom' : 'right'}
                onCloseAutoFocus={onCloseAutoFocus}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                {changeRequest !== null && (
                    <ChangeRequestSheetBody
                        changeRequest={changeRequest}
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
