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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { reject } from '@/routes/staff/change-requests';

/** Bagian item `changeRequests.data` yang dipakai dialog (D-176). */
export type RejectChangeRequestTarget = {
    id: number;
    patient_name: string;
    requested_by_name: string;
};

/** Isi dialog; Radix membuang isi saat tertutup, jadi membuka lagi selalu tanpa catatan/galat lama (pola D-174). */
function RejectChangeRequestBody({
    target,
    onOpenChange,
    onRejected,
    cancelRef,
}: {
    target: RejectChangeRequestTarget;
    onOpenChange: (open: boolean) => void;
    onRejected: () => void;
    cancelRef: RefObject<HTMLButtonElement | null>;
}) {
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const fieldRef = useRef<HTMLTextAreaElement>(null);

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            reject.url(target.id),
            { review_note: note },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-175).
                onSuccess: () => {
                    onOpenChange(false);
                    onRejected();
                },
                onError: (received) => {
                    setErrors(received);

                    if (received.review_note) {
                        fieldRef.current?.focus();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const fieldError = errors.review_note;
    // Galat selain field (`change_request` keputusan ulang, D-175) tampil sebagai alert danger (design/04 §9.4).
    const otherError = Object.entries(errors).find(
        ([key]) => key !== 'review_note',
    )?.[1];

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Tolak permintaan perubahan untuk {target.patient_name}?
                </DialogTitle>
                <DialogDescription className="break-words">
                    {target.requested_by_name} dapat membaca catatan ini di
                    halaman Permintaan perubahan.
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger" data-test="reject-change-request-error">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor="review_note">Catatan penolakan</Label>
                <Textarea
                    ref={fieldRef}
                    id="review_note"
                    name="review_note"
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                    aria-invalid={fieldError ? true : undefined}
                    aria-describedby={
                        fieldError ? 'review_note-error' : undefined
                    }
                />
                <InputError id="review_note-error" message={fieldError} />
            </div>

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-reject-change-request-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-reject-change-request-button"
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
 * Dialog tolak permintaan perubahan (design/06 §4, design/04 §8.1, teks D-177 b): judul menyebut pasien, satu kalimat
 * akibat (pengaju membaca catatan), "Catatan penolakan" wajib (D-175; galat di bawah field + fokus), "Kembali" (fokus awal)
 * + "Tolak" (destructive). POST `staff.change-requests.reject`.
 */
export function RejectChangeRequestDialog({
    target,
    open,
    onOpenChange,
    onRejected,
    onCloseAutoFocus,
}: {
    target: RejectChangeRequestTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRejected: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="reject-change-request-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04 §8.1).
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RejectChangeRequestBody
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
