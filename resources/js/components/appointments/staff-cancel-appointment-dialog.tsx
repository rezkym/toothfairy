import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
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
import {
    reasonHelpIds,
    useAppointmentWhatsappSend,
    whatsappHintId,
    WhatsappReasonHint,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import { cancel } from '@/routes/staff/appointments';

const FIELD = 'cancellation_reason';
const HINT_ID = `${FIELD}-hint`;

/** Teks bantuan field (design/04-components/01-buttons-forms.md §3), pola `tooth-condition-sheet.tsx`. */
const HELP = 'text-sm text-muted-foreground';

/** Bagian pendaftaran yang dipakai dialog (nama pasien untuk judul, id untuk route). */
export type StaffCancelTarget = { id: number; patientName: string };

/**
 * Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu tanpa alasan/galat lama.
 */
function StaffCancelDialogBody({
    target,
    onOpenChange,
    backRef,
}: {
    target: StaffCancelTarget;
    onOpenChange: (open: boolean) => void;
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const fieldRef = useRef<HTMLInputElement>(null);
    // Pop-up Kirim WhatsApp (domains/09-notifications/ui.md §3.3, D-847).
    const whatsapp = useAppointmentWhatsappSend([target.id], 'cancel');

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            cancel.url(target.id),
            { cancellation_reason: reason, ...whatsapp.fields() },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-130).
                onSuccess: () => onOpenChange(false),
                onError: (received) => {
                    setErrors(received);

                    if (received.cancellation_reason) {
                        fieldRef.current?.focus();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const fieldError = errors.cancellation_reason;
    // Galat selain field (mis. `status` sudah tidak boleh dibatalkan) = alert danger di dalam dialog, tanpa toast ganda
    // (design/04-components/05-overlays-feedback.md §7).
    const otherError = Object.entries(errors).find(
        ([key]) => key !== 'cancellation_reason',
    )?.[1];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Batalkan pendaftaran {target.patientName}?
                </DialogTitle>
                <DialogDescription>
                    Pemilik akun pasien akan menerima notifikasi beserta
                    alasannya.
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger" data-test="cancel-error">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor="cancellation_reason">Alasan pembatalan</Label>
                <Input
                    ref={fieldRef}
                    id="cancellation_reason"
                    name="cancellation_reason"
                    maxLength={255}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    className="bg-card"
                    {...errorProps(
                        errors,
                        FIELD,
                        reasonHelpIds(whatsapp, FIELD, [HINT_ID]),
                    )}
                />
                {/* D-220 (3): teks alasan tampil di audit log (D-218). */}
                <p id={HINT_ID} className={HELP}>
                    Jangan menulis NIK, alamat, atau data medis.
                </p>
                {/* D-845: petunjuk kedua, hanya bila pesan akan dikirim (G-6: petunjuk lama tetap). */}
                {whatsapp.showsReasonHint && (
                    <WhatsappReasonHint id={whatsappHintId(FIELD)} />
                )}
                <InputError
                    id="cancellation_reason-error"
                    message={fieldError}
                />
            </div>

            <WhatsappSendChoice choice={whatsapp} />

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-appointment-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing || whatsapp.blocksSubmit}
                    data-test="cancel-appointment-confirm"
                >
                    {processing && <Spinner />}
                    Batalkan pendaftaran
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog "Batalkan pendaftaran" petugas (design/04-components/05-overlays-feedback.md §1, design/05-ux-writing.md §8, D-142 butir 1): judul menyebut nama pasien, satu
 * kalimat akibat, field "Alasan pembatalan" wajib (galat di bawah field), "Kembali" (fokus awal) + "Batalkan pendaftaran"
 * (destructive). POST `staff.appointments.cancel` (D-130).
 */
export function StaffCancelAppointmentDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: StaffCancelTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="cancel-appointment-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <StaffCancelDialogBody
                        target={target}
                        onOpenChange={onOpenChange}
                        backRef={backRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
