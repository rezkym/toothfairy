import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import {
    PendingRow,
    QueuedRow,
} from '@/components/assistant-calendar/panels/session-list-rows';
import {
    isReorderable,
    SessionReorderList,
} from '@/components/assistant-calendar/panels/session-reorder-list';
import { RejectDialog } from '@/components/appointments/reject-dialog';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { formatSessionTime } from '@/components/sessions/session-options';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatLongDate } from '@/lib/format-date';
import { approve } from '@/routes/staff/appointments';
import { reorder } from '@/routes/staff/queue';
import type {
    CalendarSession,
    SessionListPanelProps,
} from '@/types/assistant-calendar';

const REASON = 'reason';

/**
 * Tambahan lokal di luar kontrak `SessionListPanelProps` (disetujui orchestrator msg_c1e26aa3134b; kontrak disusulkan
 * setelah penggabungan): `isFirst` untuk tombol tutup (§16.3) dan `onOpenWalkIn` untuk "Daftarkan pasien".
 */
export type SessionListPanelExtraProps = {
    isFirst: boolean;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
};

/**
 * Panel daftar pasien sesi (design/04 §14.12; D-313, D-317 (iv)): isi dari props kalender terbaru (ikut polling, tanpa
 * endpoint); sesi hilang = panel menutup diri. Daftar penuh kotak berantrean (urut `sort_order` dari server) lalu
 * kotak menunggu; klik baris membuka detail di atasnya; "Pindahkan {nama}" per baris; Setujui/Tolak pending selalu
 * tampak; "Daftarkan pasien" atau alasan walk-in; mode "Atur urutan" (salinan urutan, polling dijeda lewat
 * `onSavingChange`, alasan wajib, `POST staff/queue/{session}/reorder` seluruh id `can_reorder`).
 */
export function SessionListPanel({
    session,
    isFirst,
    onOpenAppointment,
    onOpenWalkIn,
    onMoveRequest,
    onChanged,
    onSavingChange,
    onClose,
}: SessionListPanelProps & SessionListPanelExtraProps) {
    useEffect(() => {
        if (session === null) {
            onClose();
        }
    }, [session, onClose]);

    if (session === null) {
        return null;
    }

    const time = formatSessionTime(session);

    return (
        <>
            <PanelHeader
                title={PANEL_TEXT.sessionList.title(time)}
                isFirst={isFirst}
                onClose={onClose}
            >
                <SessionMeta session={session} />
            </PanelHeader>
            <SessionListBody
                // Mode urut ulang memakai salinan saat dibuka; sesi lain = isi baru.
                key={session.id}
                session={session}
                time={time}
                onOpenAppointment={onOpenAppointment}
                onOpenWalkIn={onOpenWalkIn}
                onMoveRequest={onMoveRequest}
                onChanged={onChanged}
                onSavingChange={onSavingChange}
            />
        </>
    );
}

function SessionMeta({ session }: { session: CalendarSession }) {
    return (
        <div className="mt-1 space-y-2 text-sm text-muted-foreground">
            <p>
                {PANEL_TEXT.sessionList.meta(
                    session.doctor_name,
                    session.branch_name,
                    formatLongDate(session.starts_at, session.branch_timezone),
                )}
            </p>
            <p className="flex flex-wrap items-center gap-2">
                <Badge tone="neutral">{session.state_label}</Badge>
                {session.is_running && (
                    <Badge tone="neutral">
                        {PANEL_TEXT.sessionList.running}
                    </Badge>
                )}
                {session.remaining_capacity === 0 && (
                    <Badge tone="neutral">{PANEL_TEXT.sessionList.full}</Badge>
                )}
                <span className="tabular-nums">
                    {PANEL_TEXT.sessionList.filled(
                        session.filled_capacity,
                        session.capacity,
                    )}
                </span>
            </p>
        </div>
    );
}

function SessionListBody({
    session,
    time,
    onOpenAppointment,
    onOpenWalkIn,
    onMoveRequest,
    onChanged,
    onSavingChange,
}: Omit<SessionListPanelProps, 'session' | 'onClose'> &
    Pick<SessionListPanelExtraProps, 'onOpenWalkIn'> & {
        session: CalendarSession;
        time: string;
    }) {
    const [order, setOrder] = useState<number[] | null>(null);
    const [reason, setReason] = useState('');
    const [announcement, setAnnouncement] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [approvingId, setApprovingId] = useState<number | null>(null);
    const [rejecting, setRejecting] = useState<{
        target: RejectTarget;
        opener: HTMLElement;
    } | null>(null);
    // Tombol "Tolak" yang membuka dialog; dibaca saat dialog sudah tertutup (state `rejecting` sudah null).
    const rejectOpenerRef = useRef<HTMLElement | null>(null);
    const boxes = session.appointments;
    const pending = session.pending_appointments ?? [];
    const reorderable = boxes.filter(isReorderable);
    const canReorder = session.can_reorder === true && reorderable.length >= 2;
    const label = PANEL_TEXT.sessionList.title(time);

    function setMode(next: number[] | null): void {
        setOrder(next);
        setReason('');
        setErrors({});
        setAnnouncement('');
        onSavingChange(next !== null);
    }

    function save(event: FormEvent): void {
        event.preventDefault();

        if (order === null) {
            return;
        }

        router.post(
            reorder.url(session.id),
            { ordered_appointment_ids: order, reason },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses dari flash server (queue.reordered).
                onSuccess: () => {
                    setMode(null);
                    onChanged();
                },
                onError: (received: Record<string, string>) =>
                    setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function approveBox(id: number): void {
        router.post(
            approve.url(id),
            {},
            {
                preserveScroll: true,
                onStart: () => setApprovingId(id),
                onSuccess: () => onChanged(),
                // 422 (sesi ditutup/berakhir): toast error pesan server + kalender dimuat ulang (§14.5a).
                onError: (received: Record<string, string>) => {
                    const message = Object.values(received)[0];

                    if (message !== undefined) {
                        toast.error(message, { duration: Infinity });
                    }

                    onChanged();
                },
                onFinish: () => setApprovingId(null),
            },
        );
    }

    const listError = Object.entries(errors).find(([key]) => key !== REASON);

    return (
        <div className="flex-1 space-y-4 overflow-y-auto p-4 md:p-6">
            {order === null ? (
                <ol aria-label={label} className="grid gap-2">
                    {boxes.map((box) => (
                        <QueuedRow
                            key={box.id}
                            box={box}
                            onOpen={(trigger) =>
                                onOpenAppointment(box.id, trigger)
                            }
                            onMove={(trigger) => onMoveRequest(box.id, trigger)}
                        />
                    ))}
                    {pending.map((box) => (
                        <PendingRow
                            key={box.id}
                            box={box}
                            sessionTime={time}
                            approving={approvingId === box.id}
                            onOpen={(trigger) =>
                                onOpenAppointment(box.id, trigger)
                            }
                            onApprove={() => approveBox(box.id)}
                            onReject={(opener) => {
                                rejectOpenerRef.current = opener;
                                setRejecting({
                                    target: {
                                        id: box.id,
                                        patientName: box.patient_name,
                                    },
                                    opener,
                                });
                            }}
                        />
                    ))}
                </ol>
            ) : (
                <form onSubmit={save} className="space-y-4">
                    {listError !== undefined && (
                        <Alert variant="danger">
                            <AlertDescription className="flex flex-col gap-2">
                                <p>{listError[1]}</p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="self-start bg-card"
                                    onClick={() => {
                                        setMode(null);
                                        onChanged();
                                    }}
                                >
                                    {PANEL_TEXT.sessionList.reload}
                                </Button>
                            </AlertDescription>
                        </Alert>
                    )}
                    <SessionReorderList
                        boxes={boxes}
                        order={order}
                        label={label}
                        disabled={processing}
                        onOrderChange={setOrder}
                        onAnnounce={setAnnouncement}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor={REASON}>
                            {PANEL_TEXT.sessionList.reason}
                        </Label>
                        <Input
                            id={REASON}
                            name={REASON}
                            maxLength={255}
                            required
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            className="bg-card"
                            {...errorProps(errors, REASON)}
                        />
                        <InputError
                            id={`${REASON}-error`}
                            message={errors[REASON]}
                        />
                    </div>
                    <div className="flex flex-col-reverse gap-2 md:flex-row md:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => setMode(null)}
                        >
                            {PANEL_TEXT.back}
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || reason.trim() === ''}
                        >
                            {processing && <Spinner />}
                            {PANEL_TEXT.sessionList.save}
                        </Button>
                    </div>
                </form>
            )}

            <p aria-live="polite" className="sr-only">
                {announcement}
            </p>

            {order === null && (
                <div className="flex flex-wrap items-center gap-3">
                    {session.walk_in.available ? (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={(event) =>
                                onOpenWalkIn(session, event.currentTarget)
                            }
                        >
                            <Plus aria-hidden />
                            {PANEL_TEXT.sessionList.register}
                        </Button>
                    ) : (
                        session.walk_in.reason !== null && (
                            <p className="text-sm text-muted-foreground">
                                {session.walk_in.reason}
                            </p>
                        )
                    )}
                    {canReorder && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                setMode(reorderable.map((box) => box.id))
                            }
                        >
                            {PANEL_TEXT.sessionList.reorder}
                        </Button>
                    )}
                </div>
            )}

            <RejectDialog
                target={rejecting?.target ?? null}
                open={rejecting !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRejecting(null);
                    }
                }}
                onRejected={onChanged}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    const opener = rejectOpenerRef.current;
                    const target =
                        opener?.isConnected === true
                            ? opener
                            : document.querySelector<HTMLElement>(
                                  '[data-test="calendar-panel-session-list"] h2',
                              );
                    target?.focus();
                }}
            />
        </div>
    );
}
