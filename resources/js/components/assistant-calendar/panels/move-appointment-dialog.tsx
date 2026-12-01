import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { toast } from 'sonner';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import {
    REASON_FIELD,
    useMoveSubmit,
} from '@/components/assistant-calendar/panels/use-move-submit';
import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import {
    formatSessionTime,
    sessionLocalDate,
} from '@/components/sessions/session-options';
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
import { Textarea } from '@/components/ui/textarea';
import { SUCCESS_TOAST_MS } from '@/lib/json-post';
import { formatShortDateInZone } from '@/lib/format-date';
import type {
    CalendarAppointment,
    CalendarSession,
    CalendarWalkInAlternative,
    MoveAppointmentDialogProps,
    MoveIntent,
} from '@/types/assistant-calendar';

/** Status yang bisa diurutkan ulang bila flag `can_reorder` belum dikirim (`ReorderQueue::REORDERABLE_STATUSES`). */
const REORDERABLE_STATUSES = ['registered', 'waiting', 'late'];

/** Sesi tujuan yang ditampilkan: sesi kalender atau sesi alternatif DL-42 dari 422. */
type TargetSummary = CalendarSession | CalendarWalkInAlternative;

/** Pilihan di dialog: posisi di sesi yang sama (indeks di antara kotak lain yang bisa diurutkan) atau sesi tujuan. */
type Choice =
    | { kind: 'reorder'; position: number }
    | { kind: 'reschedule'; sessionId: number }
    | null;

function canReorderBox(box: CalendarAppointment): boolean {
    return box.can_reorder ?? REORDERABLE_STATUSES.includes(box.status);
}

/** Kotak lain di sesi asal yang ikut diurutkan (urut `sort_order` dari props), tanpa kotak yang dipindah. */
function reorderSiblings(
    session: CalendarSession,
    appointmentId: number,
): CalendarAppointment[] {
    return session.appointments.filter(
        (box) => box.id !== appointmentId && canReorderBox(box),
    );
}

function initialChoice(
    intent: MoveIntent | null,
    appointmentId: number,
): Choice {
    if (intent === null) {
        return null;
    }

    if (intent.kind === 'reschedule') {
        return { kind: 'reschedule', sessionId: intent.target_session_id };
    }

    return {
        kind: 'reorder',
        position: Math.max(
            0,
            intent.ordered_appointment_ids.indexOf(appointmentId),
        ),
    };
}

/** Sesi tujuan unik per `id` (sesi lintas tengah malam muncul dua kali di Week), tanpa sesi asal. */
function uniqueTargets(
    sessions: CalendarSession[],
    originId: number,
): CalendarSession[] {
    const seen = new Set<number>([originId]);

    return sessions.filter((session) => {
        if (seen.has(session.id)) {
            return false;
        }

        seen.add(session.id);

        return true;
    });
}

/** "{jam}–{jam} WIB" + ", {tanggal pendek}" bila tanggalnya beda dengan sesi asal. */
function sessionLabel(target: TargetSummary, origin: CalendarSession): string {
    const zone = target.branch_timezone;
    const sameDay =
        sessionLocalDate(target.starts_at, zone) ===
        sessionLocalDate(origin.starts_at, origin.branch_timezone);
    const time = formatSessionTime(target);

    return sameDay
        ? time
        : `${time}, ${formatShortDateInZone(target.starts_at, zone)}`;
}

/**
 * Dialog Pindahkan (design/04 §14.13, D-316; kontrak `MoveAppointmentDialogProps`): satu komponen untuk lepas drag
 * (`initialIntent` terisi) dan tombol "Pindahkan…" (pilihan di dialog). Pilihan: posisi di sesi yang sama (urut ulang,
 * bila kotak dan sesi boleh diurutkan), sesi tujuan dari tampilan yang terbuka (bila boleh dipindah), atau tautan
 * "Pilih tanggal lain". Alasan wajib; "Kembali" fokus awal; Esc/Kembali menutup tanpa request. Halaman menjeda polling
 * selama `open`.
 */
export function MoveAppointmentDialog(props: MoveAppointmentDialogProps) {
    const { open, onClose } = props;
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
        >
            <DialogContent
                data-test="move-appointment-dialog"
                className="max-h-svh overflow-y-auto"
                onOpenAutoFocus={(event) => {
                    // Pindah sesi membatalkan jadwal lama: fokus awal di "Kembali" (design/04 §8.1, §14.13).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
            >
                {/* Isi dipasang ulang tiap kotak/niat berganti agar pilihan dan alasan lama tidak terbawa. */}
                <MoveDialogBody
                    key={`${props.appointment.id}-${JSON.stringify(props.initialIntent)}`}
                    {...props}
                    backRef={backRef}
                />
            </DialogContent>
        </Dialog>
    );
}

function MoveDialogBody({
    appointment,
    session,
    initialIntent,
    targetSessions,
    otherDateHref,
    onClose,
    onMoved,
    backRef,
}: MoveAppointmentDialogProps & {
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const [choice, setChoice] = useState<Choice>(() =>
        initialChoice(initialIntent, appointment.id),
    );
    const [alternative, setAlternative] =
        useState<CalendarWalkInAlternative | null>(null);
    const [reason, setReason] = useState('');
    const reasonRef = useRef<HTMLTextAreaElement>(null);
    const siblings = reorderSiblings(session, appointment.id);
    const canReorder =
        session.can_reorder === true &&
        appointment.can_reorder === true &&
        siblings.length > 0;
    const canReschedule = appointment.can_reschedule === true;
    const targets = canReschedule
        ? uniqueTargets(targetSessions, session.id)
        : [];
    const target: TargetSummary | null =
        choice?.kind === 'reschedule'
            ? alternative?.id === choice.sessionId
                ? alternative
                : (targets.find((item) => item.id === choice.sessionId) ??
                  null)
            : null;
    const submit = useMoveSubmit({
        onAccessLost: onClose,
        onReordered: () => onMoved(),
        onRescheduled: (booking) => {
            toast.success(
                PANEL_TEXT.move.moved(
                    appointment.patient_name,
                    target === null ? '' : formatSessionTime(target),
                    booking.appointment.queue_number,
                ),
                { duration: SUCCESS_TOAST_MS },
            );
            onMoved(booking.appointment.id);
        },
    });
    const isReorder = choice?.kind === 'reorder';
    const name = appointment.patient_name;
    const title =
        choice === null
            ? PANEL_TEXT.move.titleButton(name)
            : isReorder
              ? PANEL_TEXT.move.titleReorder(name)
              : PANEL_TEXT.move.titleReschedule(
                    name,
                    target === null ? '' : sessionLabel(target, session),
                );
    const reasonLabel = isReorder
        ? PANEL_TEXT.move.reasonReorder
        : PANEL_TEXT.move.reasonReschedule;
    const canSubmit =
        choice !== null &&
        (isReorder || target !== null) &&
        reason.trim() !== '' &&
        !submit.processing;

    function choose(next: Choice): void {
        setChoice(next);
        submit.reset();
    }

    function onSubmit(event: FormEvent): void {
        event.preventDefault();

        if (!canSubmit || choice === null) {
            return;
        }

        if (choice.kind === 'reorder') {
            const ordered = siblings.map((box) => box.id);
            ordered.splice(choice.position, 0, appointment.id);
            submit.submitReorder(session.id, ordered, reason);

            return;
        }

        void submit.submitReschedule(appointment.id, choice.sessionId, reason);
    }

    const showOptions =
        initialIntent === null || canReorder || targets.length > 0;

    return (
        <form onSubmit={onSubmit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">{title}</DialogTitle>
                {choice !== null && (
                    <DialogDescription>
                        {isReorder
                            ? PANEL_TEXT.move.effectReorder
                            : PANEL_TEXT.move.effectReschedule}
                    </DialogDescription>
                )}
            </DialogHeader>

            {showOptions && (
                <div className="grid gap-2">
                    <p id="move-destination" className="text-sm font-medium">
                        {PANEL_TEXT.move.destination}
                    </p>
                    <div
                        role="radiogroup"
                        aria-labelledby="move-destination"
                        className="grid gap-2"
                    >
                        {canReorder && (
                            <ChoiceRow
                                label={PANEL_TEXT.move.stayInSession}
                                checked={isReorder}
                                onChange={() =>
                                    choose({
                                        kind: 'reorder',
                                        position: Math.max(
                                            0,
                                            session.appointments
                                                .filter(canReorderBox)
                                                .findIndex(
                                                    (box) =>
                                                        box.id ===
                                                        appointment.id,
                                                ),
                                        ),
                                    })
                                }
                            />
                        )}
                        {targets.map((item) => {
                            const available =
                                item.move_target?.available ?? false;

                            return (
                                <ChoiceRow
                                    key={item.id}
                                    label={PANEL_TEXT.move.sessionRow(
                                        formatSessionTime(item),
                                        item.doctor_name,
                                        item.branch_name,
                                        item.remaining_capacity,
                                    )}
                                    detail={
                                        sessionLabel(item, session) ===
                                        formatSessionTime(item)
                                            ? null
                                            : formatShortDateInZone(
                                                  item.starts_at,
                                                  item.branch_timezone,
                                              )
                                    }
                                    disabledReason={
                                        available
                                            ? null
                                            : (item.move_target?.reason ?? '')
                                    }
                                    checked={
                                        choice?.kind === 'reschedule' &&
                                        choice.sessionId === item.id
                                    }
                                    onChange={() =>
                                        choose({
                                            kind: 'reschedule',
                                            sessionId: item.id,
                                        })
                                    }
                                />
                            );
                        })}
                    </div>
                    {otherDateHref !== null && canReschedule && (
                        <Button
                            asChild
                            variant="link"
                            className="h-auto justify-start px-0"
                        >
                            <a href={otherDateHref}>
                                {PANEL_TEXT.move.otherDate}
                            </a>
                        </Button>
                    )}
                </div>
            )}

            {isReorder && choice.kind === 'reorder' && (
                <div className="grid gap-2">
                    <Label htmlFor="move-position">
                        {PANEL_TEXT.move.position}
                    </Label>
                    <Select
                        value={String(choice.position)}
                        onValueChange={(value) =>
                            choose({ kind: 'reorder', position: Number(value) })
                        }
                    >
                        <SelectTrigger
                            id="move-position"
                            className={`${SELECT_TRIGGER} min-h-11 py-2 text-left whitespace-normal data-[size=default]:h-auto *:data-[slot=select-value]:line-clamp-none md:min-h-10 md:py-1.5 md:data-[size=default]:h-auto`}
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {[null, ...siblings].map((box, index) => (
                                <SelectItem
                                    key={box?.id ?? 'first'}
                                    value={String(index)}
                                    className={SELECT_ITEM}
                                >
                                    {box === null
                                        ? PANEL_TEXT.move.positionFirst
                                        : PANEL_TEXT.move.positionAfter(
                                              box.queue_number,
                                              box.patient_name,
                                          )}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}

            {submit.problem !== null && (
                <Alert variant="danger" data-test="move-error">
                    <AlertDescription className="flex flex-col gap-2">
                        <p>{submit.problem.message}</p>
                        {submit.problem.reload && (
                            <Button
                                type="button"
                                variant="outline"
                                className="self-start bg-card"
                                onClick={() => router.reload()}
                            >
                                {PANEL_TEXT.move.reload}
                            </Button>
                        )}
                        {submit.problem.alternatives !== null &&
                            submit.problem.alternatives.length > 0 && (
                                <Alternatives
                                    alternatives={submit.problem.alternatives}
                                    origin={session}
                                    onSelect={(picked) => {
                                        setAlternative(picked);
                                        choose({
                                            kind: 'reschedule',
                                            sessionId: picked.id,
                                        });
                                    }}
                                />
                            )}
                    </AlertDescription>
                </Alert>
            )}

            {choice !== null && (
                <div className="grid gap-2">
                    <Label htmlFor={REASON_FIELD}>{reasonLabel}</Label>
                    <Textarea
                        ref={reasonRef}
                        id={REASON_FIELD}
                        name={REASON_FIELD}
                        maxLength={255}
                        required
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        className="bg-card"
                        {...errorProps(submit.errors, REASON_FIELD)}
                    />
                    <InputError
                        id={`${REASON_FIELD}-error`}
                        message={submit.errors[REASON_FIELD]}
                    />
                </div>
            )}

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    onClick={onClose}
                >
                    {PANEL_TEXT.back}
                </Button>
                <Button type="submit" disabled={!canSubmit}>
                    {submit.processing && <Spinner />}
                    {isReorder
                        ? PANEL_TEXT.move.submitReorder
                        : PANEL_TEXT.move.submitReschedule}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Satu baris radio grup "Tujuan"; sesi yang tidak tersedia nonaktif dengan alasan server di bawahnya. */
function ChoiceRow({
    label,
    detail = null,
    disabledReason = null,
    checked,
    onChange,
}: {
    label: string;
    detail?: string | null;
    disabledReason?: string | null;
    checked: boolean;
    onChange: () => void;
}) {
    const disabled = disabledReason !== null;

    return (
        <label className="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-border bg-card px-3 py-2.5 has-checked:border-primary has-checked:bg-primary-soft has-disabled:cursor-not-allowed has-disabled:bg-muted md:min-h-10">
            <input
                type="radio"
                name="move-destination"
                checked={checked}
                disabled={disabled}
                onChange={onChange}
                className="mt-0.5 size-4 shrink-0 accent-primary"
            />
            <span className="min-w-0 text-sm">
                <span className="block tabular-nums">{label}</span>
                {detail !== null && (
                    <span className="block text-muted-foreground tabular-nums">
                        {detail}
                    </span>
                )}
                {disabled && disabledReason !== '' && (
                    <span className="block text-muted-foreground">
                        {disabledReason}
                    </span>
                )}
            </span>
        </label>
    );
}

/** Sesi alternatif DL-42 pada 422 kuota penuh (maks 5 dari server): memilih = ganti sesi tujuan di dialog. */
function Alternatives({
    alternatives,
    origin,
    onSelect,
}: {
    alternatives: CalendarWalkInAlternative[];
    origin: CalendarSession;
    onSelect: (alternative: CalendarWalkInAlternative) => void;
}) {
    return (
        <div className="flex flex-col gap-2">
            <p className="font-medium">{PANEL_TEXT.move.alternatives}</p>
            <ul className="flex flex-col gap-2">
                {alternatives.map((item) => (
                    <li key={item.id}>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-auto min-h-11 w-full flex-col items-start gap-0.5 bg-card py-2 text-left md:min-h-10"
                            onClick={() => onSelect(item)}
                        >
                            <span className="text-sm font-medium tabular-nums">
                                {sessionLabel(item, origin)}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {`${item.doctor_name} · ${item.branch_name} · ${PANEL_TEXT.walkIn.remainingShort(item.remaining_capacity)}`}
                            </span>
                        </Button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
