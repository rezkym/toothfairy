import { useEffect, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';

import { sessionLocalTime } from '@/components/sessions/session-options';
import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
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
import { STAFF_REASON_MAX_LENGTH } from '@/components/staff-reason';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Textarea } from '@/components/ui/textarea';
import {
    reasonHelpIds,
    useAppointmentWhatsappSend,
    whatsappHintId,
    WhatsappReasonHint,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import { formatWeekdayDayMonth } from '@/lib/format-date';

const REASON_FIELD = 'reason';

/**
 * Dialog konfirmasi pindah jadwal oleh petugas (domains/04-booking/ui.md §3.1, design/04-components/05-overlays-feedback.md §1, D-35, teks D-143 butir 6): judul "Pindahkan
 * {nama} ke {Sel 10 Nov 08.00}?", satu kalimat akibat (jadwal lama langsung dibatalkan), kolom "Alasan pindah jadwal"
 * (wajib, maksimal 255, D-434), "Kembali" (outline, fokus awal karena jadwal lama dibatalkan) + "Ubah jadwal" (default,
 * nonaktif selama alasan kosong). Dialog tidak mengirim apa pun: pemanggil menerima alasan dan field `whatsapp_*` pop-up Kirim
 * WhatsApp (domains/09-notifications/ui.md §3.3, D-847) lewat `onConfirm`, mengirim POST, dan menutup dialog bila berhasil. Galat 422
 * `reason` tampil di bawah kolom (`reasonError`); galat `whatsapp_*` tampil sebagai alert di dalam dialog (`whatsappError`); galat
 * lain tampil di panel halaman setelah pemanggil menutup dialog.
 */
export function RescheduleConfirmDialog({
    open,
    onOpenChange,
    onConfirm,
    onCloseAutoFocus,
    appointmentId,
    patientName,
    referenceNumber,
    session,
    reasonError,
    whatsappError,
    processing = false,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: (
        reason: string,
        whatsappFields: Record<string, unknown>,
    ) => void;
    onCloseAutoFocus?: (event: Event) => void;
    /** Pendaftaran lama yang dipindah: pratinjau penerima WhatsApp aksi `reschedule`. */
    appointmentId: number;
    patientName: string;
    referenceNumber: string;
    session: { starts_at: string; branch_timezone: string };
    reasonError?: string;
    whatsappError?: string;
    processing?: boolean;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="reschedule-confirm-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <RescheduleConfirmBody
                    backRef={backRef}
                    onOpenChange={onOpenChange}
                    onConfirm={onConfirm}
                    appointmentId={appointmentId}
                    patientName={patientName}
                    referenceNumber={referenceNumber}
                    session={session}
                    reasonError={reasonError}
                    whatsappError={whatsappError}
                    processing={processing}
                />
            </DialogContent>
        </Dialog>
    );
}

/** Isi dialog; Radix membuangnya saat tertutup, jadi membuka lagi selalu tanpa alasan lama. */
function RescheduleConfirmBody({
    backRef,
    onOpenChange,
    onConfirm,
    appointmentId,
    patientName,
    referenceNumber,
    session,
    reasonError,
    whatsappError,
    processing,
}: {
    backRef: RefObject<HTMLButtonElement | null>;
    onOpenChange: (open: boolean) => void;
    onConfirm: (
        reason: string,
        whatsappFields: Record<string, unknown>,
    ) => void;
    appointmentId: number;
    patientName: string;
    referenceNumber: string;
    session: { starts_at: string; branch_timezone: string };
    reasonError?: string;
    whatsappError?: string;
    processing: boolean;
}) {
    const [reason, setReason] = useState('');
    const whatsapp = useAppointmentWhatsappSend([appointmentId], 'reschedule');
    const reasonRef = useRef<HTMLTextAreaElement>(null);
    const shownError = useRef(reasonError);
    const zone = session.branch_timezone;
    const target = `${formatWeekdayDayMonth(session.starts_at, zone)} ${sessionLocalTime(session.starts_at, zone).replace(':', '.')}`;
    const canSubmit =
        reason.trim() !== '' && !processing && !whatsapp.blocksSubmit;

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat field baru memindahkan fokus ke kolomnya;
    // galat yang sudah ada saat dialog dibuka tidak mengubah fokus awal "Kembali".
    useEffect(() => {
        if (reasonError && reasonError !== shownError.current) {
            reasonRef.current?.focus();
        }

        shownError.current = reasonError;
    }, [reasonError]);

    function submit(event: FormEvent) {
        event.preventDefault();

        if (canSubmit) {
            onConfirm(reason.trim(), whatsapp.fields());
        }
    }

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    {`Pindahkan ${patientName} ke ${target}?`}
                </DialogTitle>
                <DialogDescription>
                    {`Jadwal lama ${referenceNumber} langsung dibatalkan dan pasien mendapat nomor antrean baru.`}
                </DialogDescription>
            </DialogHeader>

            {whatsappError !== undefined && (
                <Alert variant="danger" data-test="reschedule-whatsapp-error">
                    <AlertDescription>{whatsappError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor={REASON_FIELD}>Alasan pindah jadwal</Label>
                <Textarea
                    ref={reasonRef}
                    id={REASON_FIELD}
                    name={REASON_FIELD}
                    maxLength={STAFF_REASON_MAX_LENGTH}
                    required
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    className="bg-card"
                    {...errorProps(
                        { [REASON_FIELD]: reasonError },
                        REASON_FIELD,
                        reasonHelpIds(whatsapp, REASON_FIELD),
                    )}
                />
                <InputError
                    id={`${REASON_FIELD}-error`}
                    message={reasonError}
                />
                {whatsapp.showsReasonHint && (
                    <WhatsappReasonHint id={whatsappHintId(REASON_FIELD)} />
                )}
            </div>

            <WhatsappSendChoice choice={whatsapp} />

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="reschedule-confirm-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    disabled={!canSubmit}
                    data-test="reschedule-confirm-submit"
                >
                    {processing && <Spinner />}
                    Ubah jadwal
                </Button>
            </DialogFooter>
        </form>
    );
}
