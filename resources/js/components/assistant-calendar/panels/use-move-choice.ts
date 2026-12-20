import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import {
    currentPosition,
    initialChoice,
    reorderSiblings,
    resolveTarget,
    uniqueTargets,
} from '@/components/assistant-calendar/panels/move-dialog-choice';
import type { Choice } from '@/components/assistant-calendar/panels/move-dialog-choice';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { useMoveSubmit } from '@/components/assistant-calendar/panels/use-move-submit';
import { formatSessionTime } from '@/components/sessions/session-options';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import { SUCCESS_TOAST_MS } from '@/lib/json-post';
import type {
    CalendarWalkInAlternative,
    MoveAppointmentDialogProps,
} from '@/types/assistant-calendar';

/**
 * Keadaan dialog Pindahkan (domains/08-assistant-calendar/ui-calendar-grid.md §3.7, D-316): pilihan (posisi di sesi yang sama atau sesi tujuan), sesi alternatif
 * DL-42 dari 422, alasan, dan kirim (urut ulang atau pindah sesi). Ganti pilihan menghapus galat kiriman sebelumnya.
 */
export function useMoveChoice({
    appointment,
    session,
    initialIntent,
    targetSessions,
    onClose,
    onMoved,
}: Pick<
    MoveAppointmentDialogProps,
    | 'appointment'
    | 'session'
    | 'initialIntent'
    | 'targetSessions'
    | 'onClose'
    | 'onMoved'
>) {
    const siblings = reorderSiblings(session, appointment.id);
    const canReorder =
        session.can_reorder && appointment.can_reorder && siblings.length > 0;
    const canReschedule = appointment.can_reschedule;
    const onlyReorder = canReorder && !canReschedule;
    const [choice, setChoice] = useState<Choice>(() =>
        initialChoice(
            initialIntent,
            appointment.id,
            onlyReorder,
            currentPosition(session, appointment.id),
        ),
    );
    const [alternative, setAlternative] =
        useState<CalendarWalkInAlternative | null>(null);
    const [reason, setReason] = useState('');
    const reasonRef = useRef<HTMLTextAreaElement>(null);
    const targets = canReschedule
        ? uniqueTargets(targetSessions, session.id)
        : [];
    const target = resolveTarget(choice, alternative, targets);
    const submit = useMoveSubmit({
        patientName: appointment.patient_name,
        onAccessLost: onClose,
        onReordered: () => onMoved(undefined, { kind: 'reorder' }),
        onRescheduled: (booking) => {
            toast.success(
                PANEL_TEXT.move.moved(
                    appointment.patient_name,
                    target === null ? '' : formatSessionTime(target),
                    booking.appointment.queue_number,
                ),
                { duration: SUCCESS_TOAST_MS },
            );
            onMoved(booking.appointment.id, { kind: 'reschedule', booking });
        },
    });
    const isReorder = choice?.kind === 'reorder';
    const canSubmit =
        choice !== null &&
        (isReorder || target !== null) &&
        reason.trim() !== '' &&
        !submit.processing;

    function choose(next: Choice): void {
        setChoice(next);
        submit.reset();
    }

    function selectAlternative(picked: CalendarWalkInAlternative): void {
        setAlternative(picked);
        choose({ kind: 'reschedule', sessionId: picked.id });
    }

    /** `whatsappFields` = pilihan pop-up Kirim WhatsApp; hanya dipakai pindah sesi (ubah urutan tidak memicu pesan). */
    function onSubmit(event: FormEvent, whatsappFields: WhatsappFields): void {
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

        void submit.submitReschedule(
            appointment.id,
            choice.sessionId,
            reason,
            whatsappFields,
        );
    }

    return {
        siblings,
        canReorder,
        canReschedule,
        onlyReorder,
        choice,
        isReorder,
        reason,
        setReason,
        reasonRef,
        targets,
        target,
        submit,
        canSubmit,
        choose,
        selectAlternative,
        onSubmit,
    };
}
