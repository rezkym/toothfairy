import type { ReactNode } from 'react';
import { REJECT_TRIGGER } from '@/components/appointments/approval-sheet';
import {
    DELEGATION_REQUEST_STATUS_TONE,
    MANAGE_VISIBILITY_LABEL,
} from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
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

/** Baris label–nilai: label abu kiri, nilai kanan (pola approval-sheet D-122). */
function Field({
    label,
    testId,
    children,
}: {
    label: string;
    testId?: string;
    children: ReactNode;
}) {
    return (
        <div className="flex items-start justify-between gap-4 border-b border-rule py-2 text-sm">
            <dt className="shrink-0 text-muted-foreground">{label}</dt>
            <dd data-test={testId} className="min-w-0 text-right break-words">
                {children}
            </dd>
        </div>
    );
}

function DelegationRequestSheetBody({
    request,
    error,
    processing,
    onApprove,
    onReject,
}: {
    request: DelegationRequest;
    error: string | null;
    processing: boolean;
    onApprove: () => void;
    onReject: () => void;
}) {
    return (
        <>
            <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                <SheetTitle className="text-xl font-semibold break-words">
                    {request.assistant_name}
                </SheetTitle>
                <SheetDescription className="break-words">
                    {`Permintaan delegasi edit · ${request.branch_name}`}
                </SheetDescription>
                <div>
                    <Badge
                        tone={DELEGATION_REQUEST_STATUS_TONE[request.status]}
                    >
                        {request.status_label}
                    </Badge>
                </div>
            </SheetHeader>

            <div className="grid min-h-0 flex-1 content-start gap-6 overflow-y-auto px-4 pb-4 md:px-6 md:pb-6">
                {error !== null && (
                    <Alert
                        variant="danger"
                        data-test="delegation-request-error"
                    >
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                <dl>
                    <Field label="Cabang">{request.branch_name}</Field>
                    <Field label="Berlaku sampai">
                        <span className="tabular-nums">
                            {formatDateTimeWithZone(
                                request.requested_valid_until,
                                request.branch_timezone,
                            )}
                        </span>
                    </Field>
                    <Field
                        label="Field"
                        testId="delegation-request-sheet-fields"
                    >
                        {request.requested_fields.length === 0 ? (
                            <span className="text-muted-foreground">—</span>
                        ) : (
                            <ul className="flex flex-wrap justify-end gap-1.5">
                                {request.requested_fields.map((field) => (
                                    <li key={field.value} className="flex-none">
                                        <Badge tone="neutral">
                                            {field.label}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Field>
                    <Field
                        label="Izin tampilan"
                        testId="delegation-request-sheet-visibility"
                    >
                        {request.can_manage_visibility
                            ? MANAGE_VISIBILITY_LABEL
                            : 'Tidak'}
                    </Field>
                </dl>

                <section className="grid gap-2">
                    <h3 className="text-base font-semibold">Alasan</h3>
                    <p
                        data-test="delegation-request-sheet-reason"
                        className="text-sm break-words whitespace-pre-wrap"
                    >
                        {request.reason}
                    </p>
                </section>
            </div>

            <SheetFooter className="mt-0 border-t border-border p-4 md:p-6">
                <div className="flex flex-col gap-2 md:flex-row-reverse md:justify-start">
                    <Button
                        type="button"
                        disabled={processing}
                        data-test="approve-delegation-request-button"
                        className={CONTROL_SIZE}
                        onClick={onApprove}
                    >
                        {processing && <Spinner />}
                        Setujui
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="reject-delegation-request-button"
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

/**
 * Sheet detail permintaan delegasi (design/06 §4, design/04 §8.2, teks D-174): judul nama asisten, cabang, badge status;
 * isi permintaan apa adanya tanpa form ubah [D-32] (cabang, berlaku sampai, field, izin tampilan, alasan). Footer "Setujui"
 * (utama) + "Tolak" (outline merah → dialog catatan). 422 approve = alert danger di sheet (design/04 §9.4).
 */
export function DelegationRequestSheet({
    request,
    open,
    error,
    processing,
    onOpenChange,
    onCloseAutoFocus,
    onApprove,
    onReject,
}: {
    request: DelegationRequest | null;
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
                data-test="delegation-request-sheet"
                side={isPhone ? 'bottom' : 'right'}
                onCloseAutoFocus={onCloseAutoFocus}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                {request !== null && (
                    <DelegationRequestSheetBody
                        request={request}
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
