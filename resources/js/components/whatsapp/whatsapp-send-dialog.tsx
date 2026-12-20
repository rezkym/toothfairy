import { useRef, useState } from 'react';
import type { FormEvent, ReactNode, RefObject } from 'react';

import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { STAFF_REASON_MAX_LENGTH } from '@/components/staff-reason';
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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    reasonHelpIds,
    useAppointmentWhatsappSend,
    useWhatsappSend,
    whatsappHintId,
    WhatsappReasonHint,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import type {
    WhatsappRecipientsState,
    WhatsappSessionChange,
} from '@/hooks/use-whatsapp-recipients';

const REASON_FIELD = 'whatsapp_reason';

/**
 * Perubahan sesi yang sudah memakai dialog ini. Batalkan sesi (`cancel`) memakai dialog yang sama di pekerjaan berikutnya; jalurnya
 * belum dipasang, jadi tipenya belum menerimanya.
 */
export type SessionDialogChange = WhatsappSessionChange;

/** `approve` = Setujui satu pendaftaran (dialog memuat pratinjau sendiri); `session` = pratinjau sudah dimuat pemanggil (sheet sesi). */
export type WhatsappSendTarget =
    | { kind: 'approve'; appointmentId: number; patientName: string }
    | {
          kind: 'session';
          change: SessionDialogChange;
          state: WhatsappRecipientsState;
      };

const TEXT = {
    approveTitle: (name: string) => `Setujui pendaftaran ${name}?`,
    approveEffect: 'Pasien mendapat nomor antrean di sesi ini.',
    approveConfirm: 'Setujui',
    sessionTitle: {
        time: (count: number) =>
            `Beri tahu ${count} pasien tentang perubahan jam sesi?`,
        cancel: (count: number) =>
            `Beri tahu ${count} pasien tentang pembatalan sesi?`,
    },
    sessionConfirm: 'Simpan perubahan',
    reasonLabel: 'Alasan (opsional)',
    back: 'Kembali',
};

/**
 * Dialog Kirim WhatsApp untuk aksi yang sebelumnya tanpa dialog (domains/09-notifications/ui.md §3.3, D-847): Setujui satu pendaftaran
 * dan ubah jam sesi. Satu tombol utama, fokus awal "Kembali", Esc menutup dan fokus kembali lewat `onCloseAutoFocus`. Dialog tidak
 * mengirim sendiri: pemanggil menerima field `whatsapp_*` lewat `onConfirm`, mengirim, dan menutup dialog bila berhasil. `errors` =
 * galat 422 yang ditampilkan di dalam dialog (galat `whatsapp_reason` di bawah kolom, lainnya alert danger).
 */
export function WhatsappSendDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
    onConfirm,
    processing,
    errors,
}: {
    target: WhatsappSendTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus?: (event: Event) => void;
    onConfirm: (fields: WhatsappFields) => void;
    processing: boolean;
    errors: Record<string, string | undefined>;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="whatsapp-send-dialog"
                // Tinggi maksimum; daftar penerima bergulir di dalam dialog, judul dan kaki tetap terlihat.
                className="flex max-h-11/12 flex-col overflow-hidden"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target?.kind === 'approve' && (
                    <ApproveBody
                        target={target}
                        backRef={backRef}
                        onOpenChange={onOpenChange}
                        onConfirm={onConfirm}
                        processing={processing}
                        errors={errors}
                    />
                )}
                {target?.kind === 'session' && (
                    <SessionBody
                        target={target}
                        backRef={backRef}
                        onOpenChange={onOpenChange}
                        onConfirm={onConfirm}
                        processing={processing}
                        errors={errors}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

type BodyProps = {
    backRef: RefObject<HTMLButtonElement | null>;
    onOpenChange: (open: boolean) => void;
    onConfirm: (fields: WhatsappFields) => void;
    processing: boolean;
    errors: Record<string, string | undefined>;
};

function ApproveBody({
    target,
    ...props
}: BodyProps & {
    target: Extract<WhatsappSendTarget, { kind: 'approve' }>;
}) {
    const choice = useAppointmentWhatsappSend(
        [target.appointmentId],
        'approve',
    );

    return (
        <DialogForm
            {...props}
            title={TEXT.approveTitle(target.patientName)}
            description={TEXT.approveEffect}
            confirmLabel={TEXT.approveConfirm}
            disabled={choice.blocksSubmit}
            onSubmit={() => props.onConfirm(choice.fields())}
        >
            <WhatsappSendChoice choice={choice} />
        </DialogForm>
    );
}

function SessionBody({
    target,
    ...props
}: BodyProps & {
    target: Extract<WhatsappSendTarget, { kind: 'session' }>;
}) {
    const choice = useWhatsappSend('many', target.state);
    const [reason, setReason] = useState('');
    const reasonError = props.errors[REASON_FIELD];

    return (
        <DialogForm
            {...props}
            title={TEXT.sessionTitle[target.change](
                target.state.recipients.length,
            )}
            confirmLabel={TEXT.sessionConfirm}
            disabled={choice.blocksSubmit}
            onSubmit={() =>
                props.onConfirm(
                    choice.value.send
                        ? { ...choice.fields(), [REASON_FIELD]: reason.trim() }
                        : choice.fields(),
                )
            }
            omitError={REASON_FIELD}
        >
            <WhatsappSendChoice choice={choice} />
            {choice.value.send && (
                <div className="grid gap-2">
                    <Label htmlFor={REASON_FIELD}>{TEXT.reasonLabel}</Label>
                    <Textarea
                        id={REASON_FIELD}
                        name={REASON_FIELD}
                        maxLength={STAFF_REASON_MAX_LENGTH}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        className="bg-card"
                        {...errorProps(
                            props.errors,
                            REASON_FIELD,
                            reasonHelpIds(choice, REASON_FIELD),
                        )}
                    />
                    <InputError
                        id={`${REASON_FIELD}-error`}
                        message={reasonError}
                    />
                    {choice.showsReasonHint && (
                        <WhatsappReasonHint id={whatsappHintId(REASON_FIELD)} />
                    )}
                </div>
            )}
        </DialogForm>
    );
}

function DialogForm({
    title,
    description,
    confirmLabel,
    disabled,
    onSubmit,
    omitError,
    backRef,
    onOpenChange,
    processing,
    errors,
    children,
}: Omit<BodyProps, 'onConfirm'> & {
    title: string;
    description?: string;
    confirmLabel: string;
    disabled: boolean;
    onSubmit: () => void;
    omitError?: string;
    children: ReactNode;
}) {
    // Galat selain kolom alasan (mis. `whatsapp_recipient`) = alert danger di dalam dialog (design/04-components/04-data-table.md §Aksi massal).
    const otherError = Object.entries(errors).find(
        ([key, message]) => key !== omitError && message !== undefined,
    )?.[1];

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!disabled && !processing) {
            onSubmit();
        }
    }

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">{title}</DialogTitle>
                {description !== undefined && (
                    <DialogDescription>{description}</DialogDescription>
                )}
            </DialogHeader>

            <div
                data-test="whatsapp-send-dialog-body"
                // `-m-1 p-1`: cincin fokus isi tidak terpotong tepi area gulir (pola dialog Pindahkan).
                className="-m-1 flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-1"
            >
                {otherError !== undefined && (
                    <Alert variant="danger" data-test="whatsapp-send-error">
                        <AlertDescription>{otherError}</AlertDescription>
                    </Alert>
                )}
                {children}
            </div>

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="whatsapp-send-back"
                    onClick={() => onOpenChange(false)}
                >
                    {TEXT.back}
                </Button>
                <Button
                    type="submit"
                    disabled={disabled || processing}
                    data-test="whatsapp-send-confirm"
                >
                    {processing && <Spinner />}
                    {confirmLabel}
                </Button>
            </DialogFooter>
        </form>
    );
}
