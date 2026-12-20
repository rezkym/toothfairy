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
import {
    useAppointmentWhatsappSend,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import { noShow } from '@/routes/staff/appointments';

/**
 * Baris yang ditandai tidak hadir. `notice` hanya ada bagi pasien tersisa setelah sesi lewat: kalimat akibat dari server (D-699) yang
 * menggantikan kalimat kedua; tanpa `notice` (pada hari sesi) kalimat lama tetap.
 */
export type MarkNoShowTarget = {
    id: number;
    patientName: string;
    notice?: string;
};

const DEFAULT_NOTICE = 'Pasien bisa dipulihkan ke antrean nanti.';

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
    // Pop-up Kirim WhatsApp (domains/09-notifications/ui.md §3.3, D-847).
    const whatsapp = useAppointmentWhatsappSend([target.id], 'no_show');

    function submit(event: FormEvent) {
        event.preventDefault();
        // Body hanya pilihan Kirim WhatsApp (D-152, D-856); toast sukses datang dari flash server.
        router.post(noShow.url(target.id), whatsapp.fields(), {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setErrors({});
            },
            onSuccess: () => onOpenChange(false),
            onError: (received) => setErrors(received),
            onFinish: () => setProcessing(false),
        });
    }

    // Galat bisnis (key `status`, D-48) = alert danger di dalam dialog, tanpa toast ganda (design/04-components/05-overlays-feedback.md §7).
    const error = Object.values(errors)[0];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Tandai {target.patientName} tidak hadir?
                </DialogTitle>
                <DialogDescription>
                    Tempat pasien di kuota sesi langsung dibuka kembali.{' '}
                    {target.notice ?? DEFAULT_NOTICE}
                </DialogDescription>
            </DialogHeader>

            {error !== undefined && (
                <Alert variant="danger" data-test="mark-no-show-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <WhatsappSendChoice choice={whatsapp} />

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="mark-no-show-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing || whatsapp.blocksSubmit}
                    data-test="mark-no-show-confirm"
                >
                    {processing && <Spinner />}
                    Tandai Tidak Hadir
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog konfirmasi "Tandai Tidak Hadir" (design/04-components/05-overlays-feedback.md §1, design/05-ux-writing.md §4 dan §8; kontrak D-152, teks D-154 butir 2): judul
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
                    // Aksi merusak: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1).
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
