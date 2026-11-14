import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { CONTROL_SIZE } from '@/components/form-sheet';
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
import { cancel } from '@/routes/staff/appointments';

/** Teks bantuan field (design/04 §2.1), pola `tooth-condition-sheet.tsx`. */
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

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            cancel.url(target.id),
            { cancellation_reason: reason },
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
    // (design/04 §9.4).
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
                    className={`${CONTROL_SIZE} bg-card`}
                    aria-invalid={fieldError ? true : undefined}
                    aria-describedby={
                        fieldError
                            ? 'cancellation_reason-hint cancellation_reason-error'
                            : 'cancellation_reason-hint'
                    }
                />
                {/* D-220 (3): teks alasan tampil di audit log (D-218). */}
                <p id="cancellation_reason-hint" className={HELP}>
                    Jangan menulis NIK, alamat, atau data medis.
                </p>
                <InputError
                    id="cancellation_reason-error"
                    message={fieldError}
                />
            </div>

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-appointment-back"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="cancel-appointment-confirm"
                    className={CONTROL_SIZE}
                >
                    {processing && <Spinner />}
                    Batalkan pendaftaran
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog "Batalkan pendaftaran" petugas (design/04 §8.1, design/07 §4, D-142 butir 1): judul menyebut nama pasien, satu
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
                    // Aksi merusak: fokus awal di "Kembali" (design/04 §8.1).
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
