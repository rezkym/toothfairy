import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorProps, FocusFirstError } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { SESSION_DELAY_REASONS } from '@/components/queue/queue-options';
import type {
    QueueDelayForm,
    QueueSessionDelay,
} from '@/components/queue/queue-options';
import {
    SELECT_ITEM,
    SELECT_TRIGGER_WRAP,
} from '@/components/schedules/practice-fields';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/staff/queue/delay';

/**
 * Sesi dan data dialog, disalin saat dialog dibuka agar polling tidak mengganti isian yang sedang diketik (D-158 butir 4). `initial` terisi saat
 * mengubah tanda yang sudah aktif, `null` saat memasang.
 */
export type SessionDelayTarget = {
    sessionId: number;
    doctorName: string;
    form: QueueDelayForm;
    initial: QueueSessionDelay | null;
};

/** `id` elemen sekaligus kunci galat 422 (domains/05-queue/backend.md §7), urut seperti tampilan; konstanta agar `FocusFirstError` tidak berulang. */
const FIELDS = ['minutes', 'reason', 'note'];
const OTHER = 'other';
const PRIVACY_NOTE =
    'Wajib diisi, hanya dilihat petugas. Jangan menulis NIK, alamat, atau data medis.';

/** Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu dari isian awal dan tanpa galat lama. */
function SessionDelayBody({
    target,
    onOpenChange,
    onSaved,
}: {
    target: SessionDelayTarget;
    onOpenChange: (open: boolean) => void;
    onSaved: () => void;
}) {
    const { initial, form } = target;
    const [minutes, setMinutes] = useState(
        initial === null ? '' : String(initial.minutes),
    );
    const [reason, setReason] = useState<string>(initial?.reason ?? '');
    const [note, setNote] = useState(initial?.note ?? '');
    // Tawaran sesi berikutnya tidak pernah tercentang di awal, juga saat mengubah (D-715).
    const [applyToFollowing, setApplyToFollowing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    function submit(event: FormEvent) {
        event.preventDefault();

        // Batas menit tidak dihitung ulang di klien: server yang memutuskan dan menjawab 422 (domains/05-queue/backend.md §7).
        router.put(
            update.url(target.sessionId),
            {
                minutes,
                reason,
                ...(reason === OTHER ? { note } : {}),
                apply_to_following: applyToFollowing,
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server.
                onSuccess: () => {
                    onSaved();
                    onOpenChange(false);
                },
                onError: (received: Errors) => setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Galat bisnis (key `status`, D-48) = alert danger di dalam dialog (design/04-components/05-overlays-feedback.md §7).
    const businessError = Object.entries(errors).find(
        ([key]) => !FIELDS.includes(key),
    )?.[1];

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <DialogHeader>
                <DialogTitle>
                    {initial === null
                        ? 'Pasang jadwal mundur'
                        : 'Ubah jadwal mundur'}
                </DialogTitle>
                <DialogDescription>
                    Pasien di sesi ini melihat perkiraan menitnya, tanpa alasan.
                </DialogDescription>
            </DialogHeader>

            {businessError !== undefined && (
                <Alert variant="danger" data-test="session-delay-error">
                    <AlertDescription>{businessError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor="minutes">Mundur (menit)</Label>
                <Input
                    id="minutes"
                    name="minutes"
                    inputMode="numeric"
                    autoComplete="off"
                    value={minutes}
                    onChange={(event) => setMinutes(event.target.value)}
                    className="bg-card tabular-nums md:max-w-xs"
                    {...errorProps(errors, 'minutes', 'minutes-help')}
                />
                <InputError id="minutes-error" message={errors.minutes} />
                <p id="minutes-help" className="text-sm text-muted-foreground">
                    Maksimal {form.max_minutes} menit, sepanjang jam praktik
                    hari itu.
                </p>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="reason">Alasan</Label>
                <Select value={reason} onValueChange={setReason}>
                    <SelectTrigger
                        id="reason"
                        className={`${SELECT_TRIGGER_WRAP} md:py-1.5`}
                        {...errorProps(errors, 'reason')}
                    >
                        <SelectValue placeholder="Pilih alasan" />
                    </SelectTrigger>
                    <SelectContent>
                        {SESSION_DELAY_REASONS.map((option) => (
                            <SelectItem
                                key={option.value}
                                value={option.value}
                                className={SELECT_ITEM}
                            >
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError id="reason-error" message={errors.reason} />
            </div>

            {reason === OTHER && (
                <div className="grid gap-2">
                    <Label htmlFor="note">Catatan</Label>
                    <Textarea
                        id="note"
                        name="note"
                        maxLength={255}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                        {...errorProps(errors, 'note', 'note-help')}
                    />
                    <InputError id="note-error" message={errors.note} />
                    <p id="note-help" className="text-sm text-muted-foreground">
                        {PRIVACY_NOTE}
                    </p>
                </div>
            )}

            {form.has_following_sessions && (
                <div className="flex min-h-11 items-center gap-3">
                    <Checkbox
                        id="apply_to_following"
                        data-test="session-delay-apply-following"
                        checked={applyToFollowing}
                        onCheckedChange={(state) =>
                            setApplyToFollowing(state === true)
                        }
                        className="size-5"
                    />
                    <Label
                        htmlFor="apply_to_following"
                        className="flex min-h-11 flex-1 items-center text-base"
                    >
                        Terapkan juga ke sesi berikutnya {target.doctorName}{' '}
                        hari ini
                    </Label>
                </div>
            )}

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-test="session-delay-back"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="session-delay-save"
                >
                    {processing && <Spinner />}
                    Simpan
                </Button>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog Pasang/Ubah jadwal mundur (domains/05-queue/ui.md §4, D-715; pola `RestoreToQueueDialog` dan `SessionQuotaDialog`): menit, alasan, catatan hanya untuk
 * "Lainnya", dan tawaran "Terapkan juga ke sesi berikutnya". Bukan aksi merusak, jadi fokus awal di isian menit. PUT `staff.queue.delay.update`; sukses
 * menutup dialog dan memberi tahu halaman lewat `onSaved`.
 */
export function SessionDelayDialog({
    target,
    open,
    onOpenChange,
    onSaved,
    onCloseAutoFocus,
}: {
    target: SessionDelayTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSaved: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="session-delay-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    document.getElementById('minutes')?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <SessionDelayBody
                        target={target}
                        onOpenChange={onOpenChange}
                        onSaved={onSaved}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
