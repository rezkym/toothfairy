import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import type { SelectedAction } from '@/components/appointments/selected-appointments-text';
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

type DialogState = { ids: number[]; open: boolean };

/**
 * Keadaan dialog aksi massal: id disalin saat dialog dibuka agar polling atau pilihan baru tidak menggeser isi dialog
 * (D-158 butir 4); id lama tetap dipakai selama dialog menutup.
 */
export function useSelectedAppointmentsDialog() {
    const [state, setState] = useState<DialogState>({ ids: [], open: false });

    return {
        ids: state.ids,
        open: state.open,
        openWith: (ids: number[]) => setState({ ids, open: true }),
        onOpenChange: (open: boolean) =>
            setState((current) => ({ ...current, open })),
    };
}

/** Fokus ke elemen pertama yang masih ada (pemicu bisa hilang karena pilihan di-reset setelah aksi selesai). */
export function focusFirstAvailable(event: Event, selectors: string[]): void {
    event.preventDefault();

    for (const selector of selectors) {
        const target = document.querySelector<HTMLElement>(selector);

        if (target) {
            target.focus();

            return;
        }
    }
}

function SelectedAppointmentsBody({
    action,
    ids,
    onOpenChange,
    onDone,
    backRef,
}: {
    action: SelectedAction;
    ids: number[];
    onOpenChange: (open: boolean) => void;
    onDone: () => void;
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    // Pop-up Kirim WhatsApp mode banyak (domains/09-notifications/ui.md §3.3, D-847).
    const whatsapp = useAppointmentWhatsappSend(
        ids,
        action.whatsappAction,
        'many',
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        // Toast ringkasan (disetujui/dilewati beserta alasan) datang dari flash server (D-271 butir 2).
        router.post(
            action.url,
            { ids, ...whatsapp.fields() },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onSuccess: () => {
                    onOpenChange(false);
                    onDone();
                },
                onError: (received) => setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Galat validasi (design/04-components/05-overlays-feedback.md §7): alert danger di dalam dialog, tanpa toast ganda.
    const error = Object.values(errors)[0];

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col gap-4">
            <DialogHeader>
                <DialogTitle>{action.title(ids.length)}</DialogTitle>
                <DialogDescription>{action.description}</DialogDescription>
            </DialogHeader>

            <div
                data-test="selected-appointments-body"
                // Daftar penerima bisa panjang (sampai satu halaman tabel): hanya isi yang bergulir, judul dan kaki tetap
                // (pola dialog Pindahkan); `-m-1 p-1` agar cincin fokus tidak terpotong.
                className="-m-1 flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-1"
            >
                {error !== undefined && (
                    <Alert
                        variant="danger"
                        data-test="selected-appointments-error"
                    >
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}
                <WhatsappSendChoice choice={whatsapp} />
            </div>

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="selected-appointments-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant={
                        action.confirmVariant === 'destructive'
                            ? 'destructive'
                            : 'default'
                    }
                    disabled={processing || whatsapp.blocksSubmit}
                    data-test="selected-appointments-confirm"
                >
                    {processing && <Spinner />}
                    {action.confirmLabel}
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog konfirmasi aksi massal untuk baris terpilih (D-271 butir 3; design/04-components/05-overlays-feedback.md §1): judul menyebut jumlah, satu kalimat
 * akibat, "Kembali" (fokus awal) + aksi. POST `{ ids }`; backend memproses satu per satu dan melaporkan yang dilewati.
 */
export function SelectedAppointmentsDialog({
    action,
    ids,
    open,
    onOpenChange,
    onDone,
    onCloseAutoFocus,
}: {
    action: SelectedAction;
    ids: number[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Dipanggil setelah aksi berhasil dikirim: mengosongkan pilihan. */
    onDone: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="selected-appointments-dialog"
                className="flex max-h-11/12 flex-col overflow-hidden"
                onOpenAutoFocus={(event) => {
                    // Aksi untuk banyak baris sekaligus: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {ids.length > 0 && (
                    <SelectedAppointmentsBody
                        action={action}
                        ids={ids}
                        onOpenChange={onOpenChange}
                        onDone={onDone}
                        backRef={backRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
