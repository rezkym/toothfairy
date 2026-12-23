import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { errorProps } from '@/components/form-sheet';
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
import {
    reasonHelpIds,
    useAppointmentWhatsappSend,
    whatsappHintId,
    WhatsappReasonHint,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import type {
    WhatsappFields,
    WhatsappSend,
} from '@/components/whatsapp/whatsapp-send-choice';

/** `restore_full`: konfirmasi memulihkan pasien Tidak Hadir ke sesi yang sudah penuh (D-640). */
export type ConfirmKind = 'cancel' | 'mark_no_show' | 'restore_full';

const REASON_FIELD = 'cancellation_reason';
const REASON_INPUT_ID = 'panel-cancellation-reason';

/**
 * Dialog konfirmasi aksi status dari panel detail (design/04-components/05-overlays-feedback.md §1, domains/08-assistant-calendar/ui-panels.md §3.10; domains/08-assistant-calendar/ui.md §4): "Batalkan pendaftaran" dengan
 * alasan wajib, atau "Tandai Tidak Hadir". Fokus awal "Kembali" (aksi merusak). Galat field di bawah isian; galat lain
 * alert danger di dalam dialog. Batal dan Tidak Hadir memuat pop-up Kirim WhatsApp (domains/09-notifications/ui.md §3.3, D-847);
 * pulihkan ke sesi penuh tidak memicu pesan. Pemanggil menjalankan kunjungan Inertia.
 */
export function StatusConfirmDialog({
    appointmentId,
    kind,
    patientName,
    processing,
    errors,
    fullSessionMessage,
    noShowNotice,
    onConfirm,
    onCancel,
}: {
    appointmentId: number;
    kind: ConfirmKind | null;
    patientName: string;
    processing: boolean;
    errors: Record<string, string>;
    fullSessionMessage: string;
    /** Kalimat akibat Tandai Tidak Hadir dari server bagi pasien tersisa setelah sesi lewat (D-699); tanpa ini kalimat lama. */
    noShowNotice?: string;
    onConfirm: (body: WhatsappFields) => void;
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
                {kind === 'restore_full' && (
                    <ConfirmBody
                        kind={kind}
                        whatsapp={null}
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
                {(kind === 'cancel' || kind === 'mark_no_show') && (
                    <MessageConfirmBody
                        appointmentId={appointmentId}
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

type BodyProps = {
    kind: ConfirmKind;
    patientName: string;
    processing: boolean;
    errors: Record<string, string>;
    fullSessionMessage: string;
    noShowNotice?: string;
    backRef: RefObject<HTMLButtonElement | null>;
    onConfirm: (body: WhatsappFields) => void;
    onCancel: () => void;
};

/** Batal atau Tidak Hadir: pratinjau penerima dimuat selama dialog terbuka (aksi `cancel` / `no_show`). */
function MessageConfirmBody({
    appointmentId,
    ...props
}: BodyProps & { appointmentId: number; kind: 'cancel' | 'mark_no_show' }) {
    const whatsapp = useAppointmentWhatsappSend(
        [appointmentId],
        props.kind === 'cancel' ? 'cancel' : 'no_show',
    );

    return <ConfirmBody {...props} whatsapp={whatsapp} />;
}

function ConfirmBody({
    kind,
    whatsapp,
    patientName,
    processing,
    errors,
    fullSessionMessage,
    noShowNotice,
    backRef,
    onConfirm,
    onCancel,
}: BodyProps & { whatsapp: WhatsappSend | null }) {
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
        const fields = whatsapp === null ? {} : whatsapp.fields();

        onConfirm(isCancel ? { [REASON_FIELD]: reason, ...fields } : fields);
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
                    <Label htmlFor={REASON_INPUT_ID}>
                        {PANEL_TEXT.cancelDialog.reasonLabel}
                    </Label>
                    <Input
                        id={REASON_INPUT_ID}
                        maxLength={STAFF_REASON_MAX_LENGTH}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        // Id isian berbeda dari nama field: galat dipetakan ke id isian agar `errorProps` membentuk id yang sama.
                        {...errorProps(
                            { [REASON_INPUT_ID]: fieldError },
                            REASON_INPUT_ID,
                            whatsapp === null
                                ? []
                                : reasonHelpIds(whatsapp, REASON_INPUT_ID),
                        )}
                    />
                    <InputError
                        id={`${REASON_INPUT_ID}-error`}
                        message={fieldError}
                    />
                    {whatsapp?.showsReasonHint && (
                        <WhatsappReasonHint
                            id={whatsappHintId(REASON_INPUT_ID)}
                        />
                    )}
                </div>
            )}

            {whatsapp !== null && <WhatsappSendChoice choice={whatsapp} />}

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
                    disabled={processing || whatsapp?.blocksSubmit === true}
                >
                    {processing && <Spinner />}
                    {text.confirm}
                </Button>
            </DialogFooter>
        </form>
    );
}
