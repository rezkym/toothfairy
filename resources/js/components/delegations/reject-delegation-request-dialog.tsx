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
import { reject } from '@/routes/staff/delegation-requests';

/** Bagian item `requests` yang dipakai dialog (D-173). */
export type RejectDelegationRequestTarget = {
    id: number;
    assistant_name: string;
};

/** Isi dialog; Radix membuang isi saat tertutup, jadi membuka lagi selalu tanpa catatan/galat lama (pola reject-dialog). */
function RejectDelegationRequestBody({
    target,
    onOpenChange,
    onRejected,
    cancelRef,
}: {
    target: RejectDelegationRequestTarget;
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
                // Toast sukses datang dari flash server (`page.flash.toast`, D-172).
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
    // Galat selain field (`delegation_request` keputusan ulang, D-172) tampil sebagai alert danger (design/04 §9.4).
    const otherError = Object.entries(errors).find(
        ([key]) => key !== 'review_note',
    )?.[1];

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Tolak permintaan delegasi {target.assistant_name}?
                </DialogTitle>
                <DialogDescription className="break-words">
                    {target.assistant_name} dapat membaca catatan ini di halaman
                    Delegasi.
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert
                    variant="danger"
                    data-test="reject-delegation-request-error"
                >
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
                    data-test="cancel-reject-delegation-request-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-reject-delegation-request-button"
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
 * Dialog tolak permintaan delegasi (design/06 §4 "dialog catatan", design/04 §8.1, teks D-174): judul menyebut asisten,
 * satu kalimat akibat, "Catatan penolakan" wajib (D-172; galat di bawah field + fokus), "Kembali" (fokus awal) + "Tolak"
 * (destructive). POST `staff.delegation-requests.reject`.
 */
export function RejectDelegationRequestDialog({
    target,
    open,
    onOpenChange,
    onRejected,
    onCloseAutoFocus,
}: {
    target: RejectDelegationRequestTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRejected: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="reject-delegation-request-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04 §8.1).
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RejectDelegationRequestBody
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
