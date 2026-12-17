import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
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
import { destroy } from '@/routes/staff/queue/delay';

export type RemoveSessionDelayTarget = { sessionId: number };

/** Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu tanpa galat lama. */
function RemoveBody({
    target,
    onOpenChange,
    onRemoved,
    backRef,
}: {
    target: RemoveSessionDelayTarget;
    onOpenChange: (open: boolean) => void;
    onRemoved: () => void;
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(event: FormEvent) {
        event.preventDefault();
        // Toast sukses datang dari flash server (domains/05-queue/backend.md §7).
        router.delete(destroy.url(target.sessionId), {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setErrors({});
            },
            onSuccess: () => {
                onRemoved();
                onOpenChange(false);
            },
            onError: (received) => setErrors(received),
            onFinish: () => setProcessing(false),
        });
    }

    // Galat bisnis (key `status`, D-48) = alert danger di dalam dialog, tanpa toast ganda (design/04-components/05-overlays-feedback.md §7).
    const error = Object.values(errors)[0];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle>Hapus jadwal mundur?</DialogTitle>
                <DialogDescription>
                    Pasien di sesi ini tidak lagi melihat perkiraan mundur. Sesi
                    lain tidak berubah.
                </DialogDescription>
            </DialogHeader>

            {error !== undefined && (
                <Alert variant="danger" data-test="remove-session-delay-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="remove-session-delay-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="remove-session-delay-confirm"
                >
                    {processing && <Spinner />}
                    Hapus
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog konfirmasi "Hapus jadwal mundur?" (domains/05-queue/ui.md §4, D-715; pola `MarkNoShowDialog`): judul, satu kalimat akibat, "Kembali" (fokus awal)
 * dan aksi destructive. DELETE `staff.queue.delay.destroy`; sukses menutup dialog dan memberi tahu halaman lewat `onRemoved`.
 */
export function RemoveSessionDelayDialog({
    target,
    open,
    onOpenChange,
    onRemoved,
    onCloseAutoFocus,
}: {
    target: RemoveSessionDelayTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRemoved: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="remove-session-delay-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RemoveBody
                        target={target}
                        onOpenChange={onOpenChange}
                        onRemoved={onRemoved}
                        backRef={backRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
