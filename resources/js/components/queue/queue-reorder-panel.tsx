import { router } from '@inertiajs/react';
import { ChevronDown, ChevronUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { CONTROL_SIZE, errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import type { QueueAppointment } from '@/components/queue/queue-options';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { reorder } from '@/routes/staff/queue';

const REASON = 'reason';

type Direction = 'up' | 'down';

const MOVE: Record<Direction, { delta: number; label: string }> = {
    up: { delta: -1, label: 'Naikkan' },
    down: { delta: 1, label: 'Turunkan' },
};

/** Tombol pindah baris; bila tombol itu nonaktif (baris di ujung), fokus ke tombol arah sebaliknya. */
function focusMoveButton(id: number, direction: Direction): void {
    const opposite: Direction = direction === 'up' ? 'down' : 'up';
    const button = (dir: Direction) =>
        document.querySelector<HTMLButtonElement>(
            `[data-test="reorder-${dir}-${id}"]`,
        );
    const target = button(direction);

    (target && !target.disabled ? target : button(opposite))?.focus();
}

/**
 * Mode "Atur urutan" (PRD QUEUE-02, design/04 §7.3; kontrak D-153; teks/pola D-154 butir 5–6): hanya baris
 * `reorder.appointment_ids` (registered/waiting/late) dengan tombol naik/turun per baris (bisa keyboard, tanpa seret-lepas),
 * fokus mengikuti baris yang dipindah + pengumuman posisi; alasan wajib (dicek server) lalu "Simpan urutan" mengirim
 * seluruh daftar ID. "Kembali" membuang perubahan. Frontend tidak menghitung `sort_order`.
 */
export function QueueReorderPanel({
    sessionId,
    appointments,
    appointmentIds,
    onClose,
}: {
    sessionId: number;
    appointments: QueueAppointment[];
    appointmentIds: number[];
    /** `true` setelah tersimpan, `false` bila petugas kembali tanpa menyimpan. */
    onClose: (saved: boolean) => void;
}) {
    const [order, setOrder] = useState(appointmentIds);
    const [reason, setReason] = useState('');
    const [announcement, setAnnouncement] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const pendingFocus = useRef<{ id: number; direction: Direction } | null>(
        null,
    );
    const reasonRef = useRef<HTMLInputElement>(null);
    const rows = order.flatMap((id) => {
        const row = appointments.find((appointment) => appointment.id === id);

        return row ? [row] : [];
    });

    // Masuk mode: fokus ke tombol pindah pertama yang aktif (turun pada baris pertama).
    useEffect(() => {
        focusMoveButton(appointmentIds[0], 'down');
    }, [appointmentIds]);

    // Fokus mengikuti baris yang baru dipindah (design/07 §5), setelah DOM-nya diperbarui.
    useEffect(() => {
        const target = pendingFocus.current;

        if (target === null) {
            return;
        }

        pendingFocus.current = null;
        focusMoveButton(target.id, target.direction);
    }, [order]);

    function move(row: QueueAppointment, direction: Direction): void {
        const from = order.indexOf(row.id);
        const to = from + MOVE[direction].delta;
        const next = [...order];

        [next[from], next[to]] = [next[to], next[from]];
        pendingFocus.current = { id: row.id, direction };
        setOrder(next);
        setAnnouncement(
            `${row.patient_name} dipindah ke posisi ${to + 1} dari ${next.length}.`,
        );
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        router.post(
            reorder.url(sessionId),
            { ordered_appointment_ids: order, reason },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (D-153).
                onSuccess: () => onClose(true),
                onError: (received) => {
                    setErrors(received);

                    if (received[REASON]) {
                        reasonRef.current?.focus();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Galat daftar (`ordered_appointment_ids` atau item `.N`) = alert danger di panel (design/04 §9.4, D-153).
    const listError = Object.entries(errors).find(
        ([key]) => key !== REASON,
    )?.[1];

    return (
        <section
            data-test="queue-reorder-panel"
            aria-labelledby="queue-reorder-title"
            className="space-y-4"
        >
            <div className="space-y-1">
                <h2
                    id="queue-reorder-title"
                    className="text-base font-semibold"
                >
                    Atur urutan
                </h2>
                <p className="text-sm text-muted-foreground">
                    Pindahkan pasien dengan tombol naik atau turun. Nomor
                    antrean tidak berubah. Pasien yang sedang diperiksa,
                    selesai, atau tidak hadir tidak ikut diatur.
                </p>
            </div>

            {listError !== undefined && (
                <Alert variant="danger" data-test="reorder-error">
                    <AlertTitle>Urutan tidak dapat disimpan</AlertTitle>
                    <AlertDescription>{listError}</AlertDescription>
                </Alert>
            )}

            <ol className="border-t border-rule">
                {rows.map((row, index) => (
                    <li
                        key={row.id}
                        data-test={`reorder-row-${row.id}`}
                        className="grid grid-cols-[3rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 border-b border-rule px-2 py-3"
                    >
                        <span
                            data-test={`reorder-number-${row.id}`}
                            className="row-span-2 text-2xl font-bold tabular-nums md:row-span-1"
                        >
                            {row.queue_number}
                        </span>
                        <div className="min-w-0 md:flex md:items-center md:gap-3">
                            <div className="min-w-0">
                                <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                    {row.patient_name}
                                </p>
                                <p className="text-sm text-muted-foreground tabular-nums">
                                    No. RM{' '}
                                    <span className="whitespace-nowrap">
                                        {row.medical_record_number}
                                    </span>
                                </p>
                            </div>
                            <Badge
                                tone={appointmentStatusTone(row.status)}
                                className="mt-1 md:mt-0"
                            >
                                {row.status_label}
                            </Badge>
                        </div>
                        <div className="row-span-2 flex gap-2 md:row-span-1">
                            {(['up', 'down'] as const).map((direction) => {
                                const Icon =
                                    direction === 'up'
                                        ? ChevronUp
                                        : ChevronDown;
                                const atEdge =
                                    direction === 'up'
                                        ? index === 0
                                        : index === rows.length - 1;

                                return (
                                    <Button
                                        key={direction}
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label={`${MOVE[direction].label} ${row.patient_name}`}
                                        data-test={`reorder-${direction}-${row.id}`}
                                        disabled={atEdge || processing}
                                        className="size-11 md:size-10"
                                        onClick={() => move(row, direction)}
                                    >
                                        <Icon aria-hidden className="size-5" />
                                    </Button>
                                );
                            })}
                        </div>
                    </li>
                ))}
            </ol>

            <p
                data-test="reorder-announcement"
                aria-live="polite"
                className="sr-only"
            >
                {announcement}
            </p>

            <form onSubmit={submit} className="grid gap-4">
                <div className="grid gap-2">
                    <Label htmlFor={REASON}>Alasan perubahan urutan</Label>
                    <Input
                        ref={reasonRef}
                        id={REASON}
                        name={REASON}
                        maxLength={255}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        className={`${CONTROL_SIZE} bg-card`}
                        {...errorProps(errors, REASON)}
                    />
                    <InputError
                        id={`${REASON}-error`}
                        message={errors[REASON]}
                    />
                </div>

                {/* Ponsel: bertumpuk penuh lebar, utama paling atas; ≥768px rata kanan, utama paling kanan (design/04 §2.2). */}
                <div className="flex flex-col-reverse gap-2 md:flex-row md:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        data-test="reorder-back"
                        className={CONTROL_SIZE}
                        onClick={() => onClose(false)}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing}
                        data-test="reorder-save"
                        className={CONTROL_SIZE}
                    >
                        {processing && <Spinner />}
                        Simpan urutan
                    </Button>
                </div>
            </form>
        </section>
    );
}
