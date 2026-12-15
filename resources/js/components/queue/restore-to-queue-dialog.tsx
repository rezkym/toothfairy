import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { restorePositionOptions } from '@/components/queue/queue-options';
import type { QueueAppointment } from '@/components/queue/queue-options';
import {
    SELECT_ITEM,
    SELECT_TRIGGER_WRAP,
} from '@/components/schedules/practice-fields';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { restore } from '@/routes/staff/appointments';

const FIELD = 'after_appointment_id';
const FULL_FIELD = 'confirm_full_session';
const LAST = 'last';

/**
 * D-640 (domains/05-queue/ui.md): konfirmasi "Sesi sudah penuh" untuk memulihkan pasien Tidak Hadir ke sesi yang kuotanya sudah terisi
 * lagi. Isi = pesan server apa adanya (di deskripsi dialog, bukan Alert, agar tidak tampil dobel); "Kembali" fokus awal, "Tetap pulihkan"
 * satu-satunya tombol utama.
 */
function FullSessionConfirm({
    message,
    processing,
    backRef,
    onSubmit,
    onBack,
}: {
    message: string;
    processing: boolean;
    backRef: RefObject<HTMLButtonElement | null>;
    onSubmit: (event: FormEvent) => void;
    onBack: () => void;
}) {
    useEffect(() => {
        backRef.current?.focus();
    }, [backRef]);

    return (
        <form onSubmit={onSubmit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle>Sesi sudah penuh</DialogTitle>
                <DialogDescription className="break-words">
                    {message}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="restore-full-back"
                    onClick={onBack}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="restore-full-confirm"
                >
                    {processing && <Spinner />}
                    Tetap pulihkan
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu dengan "Paling akhir" dan tanpa galat. */
function RestoreBody({
    target,
    appointments,
    onOpenChange,
    fieldRef,
}: {
    target: QueueAppointment;
    appointments: QueueAppointment[];
    onOpenChange: (open: boolean) => void;
    fieldRef: RefObject<HTMLButtonElement | null>;
}) {
    const [position, setPosition] = useState(LAST);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    // D-640: pesan server "sesi sudah penuh" membuka konfirmasi di dialog yang sama; posisi pilihan tetap di state ini.
    const [fullMessage, setFullMessage] = useState<string | null>(null);
    const backRef = useRef<HTMLButtonElement>(null);

    function send(confirmFull: boolean) {
        router.post(
            restore.url(target.id),
            {
                [FIELD]: position === LAST ? null : Number(position),
                ...(confirmFull ? { [FULL_FIELD]: true } : {}),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (D-152).
                onSuccess: () => onOpenChange(false),
                onError: (received) => {
                    if (received[FULL_FIELD]) {
                        setFullMessage(received[FULL_FIELD]);

                        return;
                    }

                    setFullMessage(null);
                    setErrors(received);

                    if (received[FIELD]) {
                        fieldRef.current?.focus();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        send(fullMessage !== null);
    }

    if (fullMessage !== null) {
        return (
            <FullSessionConfirm
                message={fullMessage}
                processing={processing}
                backRef={backRef}
                onSubmit={submit}
                onBack={() => onOpenChange(false)}
            />
        );
    }

    // Galat selain posisi (key `status`, D-48) = alert danger di dalam dialog (design/04-components/05-overlays-feedback.md §7).
    const otherError = Object.entries(errors).find(
        ([key]) => key !== FIELD,
    )?.[1];

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Pulihkan {target.patient_name} ke antrean?
                </DialogTitle>
                <DialogDescription>
                    Status menjadi Menunggu. Nomor antrean tidak berubah.
                </DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger" data-test="restore-error">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor={FIELD}>Posisi di antrean</Label>
                <Select value={position} onValueChange={setPosition}>
                    <SelectTrigger
                        ref={fieldRef}
                        id={FIELD}
                        // Nama panjang dibungkus, bukan melebarkan dialog di ponsel (pola pemilih sesi D-149; `text-clip` menimpa `truncate` kit D-334); `md:py-1.5` agar satu baris
                        // tetap 40px di ≥768px (design/04-components/01-buttons-forms.md §4).
                        className={`${SELECT_TRIGGER_WRAP} md:py-1.5`}
                        {...errorProps(errors, FIELD)}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {restorePositionOptions(appointments, target.id).map(
                            (option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                    className={SELECT_ITEM}
                                >
                                    {option.label}
                                </SelectItem>
                            ),
                        )}
                    </SelectContent>
                </Select>
                <InputError id={`${FIELD}-error`} message={errors[FIELD]} />
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-test="restore-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="restore-confirm"
                >
                    {processing && <Spinner />}
                    Pulihkan ke antrean
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog "Pulihkan ke antrean" (PRD QUEUE-08; kontrak D-152; teks D-154 butir 3): judul bernama pasien, satu kalimat
 * akibat, pemilih "Posisi di antrean" ("Paling akhir" default), "Kembali" + "Pulihkan ke antrean" (utama dialog). Bukan
 * aksi merusak, jadi fokus awal di pemilih posisi. POST `staff.appointments.restore` `{after_appointment_id}`.
 */
export function RestoreToQueueDialog({
    target,
    appointments,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: QueueAppointment | null;
    appointments: QueueAppointment[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const fieldRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="restore-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    fieldRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RestoreBody
                        target={target}
                        appointments={appointments}
                        onOpenChange={onOpenChange}
                        fieldRef={fieldRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
