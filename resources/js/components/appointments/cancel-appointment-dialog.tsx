import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { CONTROL_SIZE } from '@/components/form-sheet';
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
import { Spinner } from '@/components/ui/spinner';
import { cancel } from '@/routes/patient/appointments';

/** Bagian pendaftaran yang dipakai dialog; `status` hanya dua yang bisa dibatalkan pasien (D-130). */
export type CancelTarget = {
    id: number;
    patientName: string;
    status: 'pending_approval' | 'registered';
};

/** Teks dialog per status (design/07 §2/§4, D-140): menarik pendaftaran menunggu vs membatalkan yang terdaftar. */
const COPY = {
    pending_approval: {
        title: 'Tarik pendaftaran',
        consequence: 'Permintaan pendaftaran ini tidak akan diproses petugas.',
    },
    registered: {
        title: 'Batalkan pendaftaran',
        consequence: 'Kuota sesi akan dibuka untuk pasien lain.',
    },
} as const;

/**
 * Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu tanpa galat lama.
 */
function CancelDialogBody({
    target,
    onOpenChange,
    onCancelled,
    backRef,
}: {
    target: CancelTarget;
    onOpenChange: (open: boolean) => void;
    onCancelled: () => void;
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const copy = COPY[target.status];

    function submit(event: FormEvent) {
        event.preventDefault();
        // Pasien tidak mengirim apa pun: server menetapkan alasan/by_staff sendiri (D-130).
        router.post(
            cancel.url(target.id),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-130).
                onSuccess: () => {
                    onOpenChange(false);
                    onCancelled();
                },
                onError: (received) => setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Galat bisnis (lewat cutoff, status, sesi selesai; key `appointment_session_id`/`status`) = alert danger di
    // dalam dialog, tanpa toast ganda (design/04 §9.4).
    const error = Object.values(errors)[0];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    {copy.title} {target.patientName}?
                </DialogTitle>
                <DialogDescription>{copy.consequence}</DialogDescription>
            </DialogHeader>

            {error !== undefined && (
                <Alert variant="danger" data-test="cancel-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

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
                    {copy.title}
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog konfirmasi "Batalkan pendaftaran"/"Tarik pendaftaran" pasien (design/04 §8.1, design/07 §4, D-140): judul
 * menyebut nama pasien, satu kalimat akibat, "Kembali" (fokus awal) + aksi destructive.
 */
export function CancelAppointmentDialog({
    target,
    open,
    onOpenChange,
    onCancelled,
    onCloseAutoFocus,
}: {
    target: CancelTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCancelled: () => void;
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
                    <CancelDialogBody
                        target={target}
                        onOpenChange={onOpenChange}
                        onCancelled={onCancelled}
                        backRef={backRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
