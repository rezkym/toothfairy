import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { STAFF_REASON_MAX_LENGTH } from '@/components/staff-reason';

/** `restore_full`: konfirmasi memulihkan pasien Tidak Hadir ke sesi yang sudah penuh (D-640). */
export type ConfirmKind = 'cancel' | 'mark_no_show' | 'restore_full';

const REASON_FIELD = 'cancellation_reason';

/**
 * Dialog konfirmasi aksi status dari panel detail (design/04-components/05-overlays-feedback.md §1, domains/08-assistant-calendar/ui-panels.md §3.10; domains/08-assistant-calendar/ui.md §4): "Batalkan pendaftaran" dengan
 * alasan wajib, atau "Tandai Tidak Hadir". Fokus awal "Kembali" (aksi merusak). Galat field di bawah isian; galat lain
 * alert danger di dalam dialog. Pemanggil menjalankan kunjungan Inertia.
 */
export function StatusConfirmDialog({
    kind,
    patientName,
    processing,
    errors,
    fullSessionMessage,
    noShowNotice,
    onConfirm,
    onCancel,
}: {
    kind: ConfirmKind | null;
    patientName: string;
    processing: boolean;
    errors: Record<string, string>;
    fullSessionMessage: string;
    /** Kalimat akibat Tandai Tidak Hadir dari server bagi pasien tersisa setelah sesi lewat (D-699); tanpa ini kalimat lama. */
    noShowNotice?: string;
    onConfirm: (body: Record<string, string>) => void;
    onCancel: () => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog
            open={kind !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onCancel();
                }
            }}
        >
            <DialogContent
                data-test="status-confirm-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
                }}
            >
                {kind !== null && (
                    <ConfirmBody
                        kind={kind}
                        patientName={patientName}
                        processing={processing}
                        errors={errors}
                        fullSessionMessage={fullSessionMessage}
                        noShowNotice={noShowNotice}
                        backRef={backRef}
                        onConfirm={onConfirm}
                        onCancel={onCancel}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ConfirmBody({
    kind,
    patientName,
    processing,
    errors,
    fullSessionMessage,
    noShowNotice,
    backRef,
    onConfirm,
    onCancel,
}: {
    kind: ConfirmKind;
    patientName: string;
    processing: boolean;
    errors: Record<string, string>;
    fullSessionMessage: string;
    noShowNotice?: string;
    backRef: RefObject<HTMLButtonElement | null>;
    onConfirm: (body: Record<string, string>) => void;
    onCancel: () => void;
}) {
    const [reason, setReason] = useState('');
    const isCancel = kind === 'cancel';
    const isRestoreFull = kind === 'restore_full';
    const text = isCancel
        ? PANEL_TEXT.cancelDialog
        : isRestoreFull
          ? PANEL_TEXT.restoreFullDialog
          : PANEL_TEXT.noShowDialog;
    // Dialog "Sesi sudah penuh" memakai pesan server apa adanya sebagai isi (D-640).
    const description = isRestoreFull
        ? fullSessionMessage
        : isCancel
          ? PANEL_TEXT.cancelDialog.description
          : noShowNotice === undefined
            ? PANEL_TEXT.noShowDialog.description
            : PANEL_TEXT.noShowDialog.descriptionWithNotice(noShowNotice);
    const fieldError = errors[REASON_FIELD];
    const otherError = Object.entries(errors).find(
        ([key]) => key !== REASON_FIELD,
    )?.[1];

    function submit(event: FormEvent) {
        event.preventDefault();
        onConfirm(isCancel ? { [REASON_FIELD]: reason } : {});
    }

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    {text.title(patientName)}
                </DialogTitle>
                <DialogDescription className="break-words">
                    {description}
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            {isCancel && (
                <div className="grid gap-2">
                    <Label htmlFor="panel-cancellation-reason">
                        {PANEL_TEXT.cancelDialog.reasonLabel}
                    </Label>
                    <Input
                        id="panel-cancellation-reason"
                        maxLength={STAFF_REASON_MAX_LENGTH}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        aria-invalid={fieldError ? true : undefined}
                        aria-describedby={
                            fieldError
                                ? 'panel-cancellation-reason-error'
                                : undefined
                        }
                    />
                    <InputError
                        id="panel-cancellation-reason-error"
                        message={fieldError}
                    />
                </div>
            )}

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    onClick={onCancel}
                >
                    {PANEL_TEXT.back}
                </Button>
                <Button
                    type="submit"
                    variant={isRestoreFull ? 'default' : 'destructive'}
                    disabled={processing}
                >
                    {processing && <Spinner />}
                    {text.confirm}
                </Button>
            </DialogFooter>
        </form>
    );
}
