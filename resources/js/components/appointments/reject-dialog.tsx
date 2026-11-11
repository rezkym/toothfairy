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
import { reject } from '@/routes/staff/appointments';

/** Bagian baris persetujuan yang dipakai dialog (D-121). */
export type RejectTarget = { id: number; patientName: string };

/**
 * Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu tanpa alasan/galat lama.
 */
function RejectDialogBody({
    target,
    onOpenChange,
    onRejected,
    cancelRef,
}: {
    target: RejectTarget;
    onOpenChange: (open: boolean) => void;
    onRejected: () => void;
    cancelRef: RefObject<HTMLButtonElement | null>;
}) {
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const fieldRef = useRef<HTMLInputElement>(null);

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            reject.url(target.id),
            { rejection_reason: reason },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-120).
                onSuccess: () => {
                    onOpenChange(false);
                    onRejected();
                },
                onError: (received) => {
                    setErrors(received);

                    if (received.rejection_reason) {
                        fieldRef.current?.focus();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const fieldError = errors.rejection_reason;
    // Galat selain field (mis. `status` keputusan ulang, D-120) tampil sebagai alert danger (design/04 §9.4).
    const otherError = Object.entries(errors).find(
        ([key]) => key !== 'rejection_reason',
    )?.[1];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    Tolak pendaftaran {target.patientName}?
                </DialogTitle>
                <DialogDescription>
                    Pasien akan menerima notifikasi beserta alasannya.
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger" data-test="reject-error">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor="rejection_reason">Alasan penolakan</Label>
                <Input
                    ref={fieldRef}
                    id="rejection_reason"
                    name="rejection_reason"
                    maxLength={255}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    className={`${CONTROL_SIZE} bg-card`}
                    aria-invalid={fieldError ? true : undefined}
                    aria-describedby={
                        fieldError ? 'rejection_reason-error' : undefined
                    }
                />
                <InputError id="rejection_reason-error" message={fieldError} />
            </div>

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-reject-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-reject-button"
                    className={CONTROL_SIZE}
                >
                    {processing && <Spinner />}
                    Tolak
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog tolak pendaftaran (design/04 §8.1, design/07 §4, D-122 butir 9): judul menyebut nama pasien, satu kalimat
 * akibat, field "Alasan penolakan" wajib (galat di bawah field), "Kembali" (fokus awal) + "Tolak" (destructive).
 */
export function RejectDialog({
    target,
    open,
    onOpenChange,
    onRejected,
    onCloseAutoFocus,
}: {
    target: RejectTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRejected: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="reject-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04 §8.1).
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RejectDialogBody
                        target={target}
                        onOpenChange={onOpenChange}
                        onRejected={onRejected}
                        cancelRef={cancelRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
