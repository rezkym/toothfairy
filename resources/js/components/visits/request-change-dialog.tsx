import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import type { MedicalRecordChanges } from '@/components/visits/staff-visit';
import { store } from '@/routes/staff/visits/medical-record/change-requests';

type BodyProps = {
    visitId: number;
    patientName: string;
    changes: MedicalRecordChanges;
    onOpenChange: (open: boolean) => void;
    onSubmitted: () => void;
};

/** Isi dialog; Radix membuang isi saat tertutup, jadi membuka lagi selalu tanpa alasan/galat lama (pola D-174). */
function RequestChangeBody({
    visitId,
    patientName,
    changes,
    onOpenChange,
    onSubmitted,
}: BodyProps) {
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const fieldRef = useRef<HTMLTextAreaElement>(null);

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            store.url(visitId),
            { proposed_values: changes.proposedValues, reason },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-175).
                onSuccess: () => {
                    onOpenChange(false);
                    onSubmitted();
                },
                onError: (received) => {
                    setErrors(received);

                    if (received.reason) {
                        fieldRef.current?.focus();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const fieldError = errors.reason;
    // `change_request` (tercakup delegasi/tanpa diff/record belum ada) dan `proposed_values` → alert danger (design/04 §9.4).
    const otherError = Object.entries(errors).find(
        ([key]) => key !== 'reason',
    )?.[1];

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Ajukan perubahan catatan medis {patientName}?
                </DialogTitle>
                <DialogDescription>
                    Dokter kunjungan akan meninjau perubahan ini. Catatan medis
                    tidak berubah sebelum disetujui.
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger" data-test="request-change-error">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <p className="text-sm font-medium">Field yang diubah</p>
                <ul
                    data-test="request-change-fields"
                    className="flex flex-wrap gap-1.5"
                >
                    {changes.fields.map((field) => (
                        <li key={field.key} className="flex-none">
                            <Badge tone="neutral">{field.label}</Badge>
                        </li>
                    ))}
                </ul>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="reason">Alasan perubahan</Label>
                <Textarea
                    ref={fieldRef}
                    id="reason"
                    name="reason"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    aria-invalid={fieldError ? true : undefined}
                    aria-describedby={fieldError ? 'reason-error' : undefined}
                />
                <InputError id="reason-error" message={fieldError} />
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-test="cancel-request-change-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="confirm-request-change-button"
                    className={CONTROL_SIZE}
                >
                    {processing && <Spinner />}
                    Ajukan perubahan
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog "Ajukan perubahan" (design/06 §4, design/04 §8.1, kontrak D-175, teks D-177 a): judul menyebut pasien, akibat,
 * chip field yang diubah, "Alasan perubahan" wajib (fokus awal; galat di bawah field), "Kembali" + "Ajukan perubahan".
 * POST `staff.visits.medical-record.change-requests.store` body `{proposed_values, reason}`. Dipakai juga tab Odontogram
 * (chip "Odontogram", `proposed_values.odontogram` = daftar entri lengkap, D-178, D-180 f).
 */
export function RequestChangeDialog({
    open,
    onCloseAutoFocus,
    changes,
    ...props
}: Omit<BodyProps, 'changes'> & {
    changes: MedicalRecordChanges | null;
    open: boolean;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={props.onOpenChange}>
            <DialogContent
                data-test="request-change-dialog"
                onOpenAutoFocus={(event) => {
                    // Bukan aksi merusak: fokus awal ke isian Alasan.
                    event.preventDefault();
                    document.getElementById('reason')?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {changes !== null && (
                    <RequestChangeBody changes={changes} {...props} />
                )}
            </DialogContent>
        </Dialog>
    );
}
