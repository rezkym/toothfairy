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
import { noShow } from '@/routes/staff/appointments';

/** Baris antrean yang ditandai tidak hadir. */
export type MarkNoShowTarget = { id: number; patientName: string };

/** Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu tanpa galat lama. */
function MarkNoShowBody({
    target,
    onOpenChange,
    backRef,
}: {
    target: MarkNoShowTarget;
    onOpenChange: (open: boolean) => void;
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(event: FormEvent) {
        event.preventDefault();
        // Body kosong (D-152); toast sukses datang dari flash server.
        router.post(
            noShow.url(target.id),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onSuccess: () => onOpenChange(false),
                onError: (received) => setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Galat bisnis (key `status`, D-48) = alert danger di dalam dialog, tanpa toast ganda (design/04 §9.4).
    const error = Object.values(errors)[0];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Tandai {target.patientName} tidak hadir?
                </DialogTitle>
                <DialogDescription>
                    Kuota sesi tetap terpakai. Pasien bisa dipulihkan ke antrean
                    nanti.
                </DialogDescription>
            </DialogHeader>

            {error !== undefined && (
                <Alert variant="danger" data-test="mark-no-show-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="mark-no-show-back"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="mark-no-show-confirm"
                    className={CONTROL_SIZE}
                >
                    {processing && <Spinner />}
                    Tandai Tidak Hadir
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog konfirmasi "Tandai Tidak Hadir" (design/04 §8.1, design/07 §2/§4; kontrak D-152, teks D-154 butir 2): judul
 * menyebut nama pasien, satu kalimat akibat, "Kembali" (fokus awal) + aksi destructive. POST `staff.appointments.no-show`.
 */
export function MarkNoShowDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: MarkNoShowTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="mark-no-show-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04 §8.1).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <MarkNoShowBody
                        target={target}
                        onOpenChange={onOpenChange}
                        backRef={backRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
