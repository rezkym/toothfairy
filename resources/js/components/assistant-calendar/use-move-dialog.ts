import { useState } from 'react';
import type { MoveDropRequest } from '@/components/assistant-calendar/use-calendar-drag';
import { create as walkInCreate } from '@/routes/staff/walk-in';
import type {
    AssistantCalendar,
    CalendarAppointment,
    CalendarSession,
    MoveAppointmentDialogProps,
    MoveDialogSource,
    MoveIntent,
} from '@/types/assistant-calendar';

type OpenMove = {
    appointmentId: number;
    sessionId: number;
    source: MoveDialogSource;
    intent: MoveIntent | null;
    trigger: HTMLElement | null;
};

type Found = { appointment: CalendarAppointment; session: CalendarSession };

function findAppointment(
    calendar: AssistantCalendar,
    appointmentId: number,
): Found | null {
    for (const column of calendar.columns) {
        for (const session of column.sessions) {
            const appointment = session.appointments.find(
                (candidate) => candidate.id === appointmentId,
            );

            if (appointment !== undefined) {
                return { appointment, session };
            }
        }
    }

    return null;
}

/** Sesi tujuan dari tampilan yang terbuka, unik per `id`, tanpa sesi asal (`MoveAppointmentDialogProps.targetSessions`). */
function targetSessions(
    calendar: AssistantCalendar,
    found: Found,
): CalendarSession[] {
    if (found.appointment.can_reschedule !== true) {
        return [];
    }

    const unique = new Map<number, CalendarSession>();

    for (const column of calendar.columns) {
        for (const session of column.sessions) {
            if (session.id !== found.session.id && !unique.has(session.id)) {
                unique.set(session.id, session);
            }
        }
    }

    return [...unique.values()];
}

type MoveDialogProps = Omit<MoveAppointmentDialogProps, 'onClose' | 'onMoved'>;

/**
 * Satu instans dialog Pindahkan milik halaman (03 §2.2, design/04 §14.13): dibuka dari lepas drag (`source = 'drag'`,
 * niat terisi) atau tombol "Pindahkan…" panel (`source = 'button'`). Isi dibaca ulang dari props kalender terbaru.
 */
export function useMoveDialog(calendar: AssistantCalendar) {
    const [open, setOpen] = useState<OpenMove | null>(null);
    const found =
        open === null ? null : findAppointment(calendar, open.appointmentId);

    function fromDrag(request: MoveDropRequest): void {
        setOpen({
            appointmentId: request.appointment.id,
            sessionId: request.session.id,
            source: 'drag',
            intent: request.intent,
            trigger: request.trigger,
        });
    }

    function fromButton(
        appointmentId: number,
        trigger: HTMLElement | null = null,
    ): void {
        const target = findAppointment(calendar, appointmentId);

        if (target !== null) {
            setOpen({
                appointmentId,
                sessionId: target.session.id,
                source: 'button',
                intent: null,
                trigger,
            });
        }
    }

    /** Tutup; fokus kembali ke pemicu (kotak atau tombol "Pindahkan…") bila masih ada. */
    function close(restoreFocus: boolean): void {
        const trigger = open?.trigger ?? null;

        setOpen(null);

        if (restoreFocus) {
            queueMicrotask(() => {
                if (trigger?.isConnected) {
                    trigger.focus();
                }
            });
        }
    }

    const props: MoveDialogProps | null =
        open === null || found === null
            ? null
            : {
                  open: true,
                  appointment: found.appointment,
                  session: found.session,
                  source: open.source,
                  initialIntent: open.intent,
                  targetSessions: targetSessions(calendar, found),
                  otherDateHref:
                      found.appointment.can_reschedule === true
                          ? walkInCreate.url({
                                query: {
                                    reschedule_appointment_id:
                                        found.appointment.id,
                                },
                            })
                          : null,
              };

    return {
        props,
        isOpen: open !== null,
        movingAppointmentId: open?.appointmentId ?? null,
        fromDrag,
        fromButton,
        close,
    };
}
