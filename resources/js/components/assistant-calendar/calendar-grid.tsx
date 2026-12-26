import { DndContext, DragOverlay } from '@dnd-kit/core';
import { useRef, useState } from 'react';
import {
    cardKeys,
    columnWidthClass,
    visibleBoxIds,
} from '@/components/assistant-calendar/calendar-grid-fit';
import type { FitContext } from '@/components/assistant-calendar/calendar-grid-fit';
import { CalendarGridColumn } from '@/components/assistant-calendar/calendar-grid-column';
import { dayAxis } from '@/components/assistant-calendar/calendar-geometry';
import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { DragGhost } from '@/components/assistant-calendar/drag-ghost';
import { HourAxis } from '@/components/assistant-calendar/hour-axis';
import { useCalendarDrag } from '@/components/assistant-calendar/use-calendar-drag';
import type { MoveDropRequest } from '@/components/assistant-calendar/use-calendar-drag';
import { useGridRovingFocus } from '@/components/assistant-calendar/use-grid-roving-focus';
import { useHeldTarget } from '@/components/assistant-calendar/use-held-target';
import { useNowTime } from '@/components/assistant-calendar/use-now-time';
import { usePendingCardFocus } from '@/components/assistant-calendar/use-pending-card-focus';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import type { ApproveTarget } from '@/components/assistant-calendar/panels/use-approve-appointment';
import { Card } from '@/components/ui/card';
import { useIsPhone } from '@/hooks/use-is-phone';
import { cn } from '@/lib/utils';
import type {
    AssistantCalendar,
    CalendarPanelsOpeners,
    CalendarSession,
    CalendarView,
} from '@/types/assistant-calendar';

type CalendarGridProps = {
    calendar: AssistantCalendar;
    view: CalendarView;
    /** Panel detail pendaftaran yang sedang terbuka (kotak ber-`aria-expanded`). */
    openAppointmentId: number | null;
    newAppointmentIds: ReadonlySet<number>;
    onOpenAppointment: CalendarPanelsOpeners['openAppointment'];
    onOpenWalkIn: CalendarPanelsOpeners['openWalkIn'];
    /** Chip "+N pasien" (D-313): membuka panel daftar pasien sesi. */
    onOpenSessionList: (
        session: CalendarSession,
        columnKey: string,
        trigger: HTMLElement,
    ) => void;
    /** Tolak cepat kotak menunggu: halaman membuka dialog alasan (D-315). */
    onReject: (target: RejectTarget, trigger: HTMLElement) => void;
    /** Setujui cepat kotak menunggu: halaman membuka dialog setujui (Kirim WhatsApp, D-847). */
    onApprove: (target: ApproveTarget, trigger: HTMLElement) => void;
    /** Kotak dilepas di tujuan sah: halaman membuka dialog Pindahkan (D-316 (5)). */
    onMoveRequest: (request: MoveDropRequest) => void;
    /** Drag aktif: halaman menjeda reload (D-316 (7)). */
    onDraggingChange: (dragging: boolean) => void;
    /** Kotak yang menunggu dialog Pindahkan (tetap bayangan sampai dialog ditutup). */
    movingAppointmentId: number | null;
    /** Pendaftaran yang kotaknya harus difokus begitu muncul (hasil walk-in/pindah, N2); null = tidak ada. */
    pendingFocusId: number | null;
    /** Kotak `pendingFocusId` sudah ada di DOM: pemanggil memfokuskan atau menjadikannya pemicu. */
    onPendingFocus: (card: HTMLElement) => void;
};

/**
 * Bingkai kalender (domains/08-assistant-calendar/ui.md §2.4–§2.7, domains/08-assistant-calendar/ui-calendar-grid.md §3.6): satu-satunya kontainer gulir mendatar, sumbu jam menempel di kiri, skala
 * tetap 80px/jam. Kolom = dokter (Day) atau hari (Week). Satu kotak dalam urutan Tab (roving tabindex, design/06-accessibility.md §Kalender asisten): panah
 * atas/bawah dalam kolom, kiri/kanan ke kolom tetangga, Home/End ke ujung kolom; selama drag panah milik sensor drag.
 */
export function CalendarGrid({
    calendar,
    view,
    openAppointmentId,
    newAppointmentIds,
    onOpenAppointment,
    onOpenWalkIn,
    onOpenSessionList,
    onReject,
    onApprove,
    onMoveRequest,
    onDraggingChange,
    movingAppointmentId,
    pendingFocusId,
    onPendingFocus,
}: CalendarGridProps) {
    const { columns } = calendar;
    // D-378 (c): Hari = sumbu dari kolom yang tampil (ponsel satu dokter), tanpa jam tambahan; Minggu = sumbu server.
    const axis =
        view === 'day' ? dayAxis(columns, calendar.axis) : calendar.axis;
    const phone = useIsPhone();
    const now = useNowTime(calendar.timezone);
    const sessionRefs = useRef(new Map<string, HTMLDivElement>());
    // Lebar kolom terukur (D-375): masuk aturan muat agar nama kotak ≥ NAME_MIN_PX di lebar mana pun.
    const [columnPx, setColumnPx] = useState<number | null>(null);
    const fitContext: FitContext = {
        phone,
        view,
        columnPx,
        axisTimezone: calendar.timezone,
    };
    const roving = useGridRovingFocus(
        columns.map((column) => cardKeys(column, fitContext)),
    );
    const { held, holdTarget } = useHeldTarget(
        movingAppointmentId,
        pendingFocusId,
    );
    const showNow =
        columns.some((column) => column.date === calendar.today) &&
        now.minute >= axis.start_hour * 60 &&
        now.minute <= axis.end_hour * 60;
    const drag = useCalendarDrag({
        columns,
        visibleQueuedIds: ({ columnKey, session }) => {
            const queued = new Set(
                session.appointments.map((appointment) => appointment.id),
            );
            const column = columns.find(
                (candidate) => candidate.key === columnKey,
            );

            if (column === undefined) {
                return [];
            }

            return visibleBoxIds(session, fitContext, column).filter((id) =>
                queued.has(id),
            );
        },
        cardElement: (key) => roving.cardRefs.current.get(key),
        sessionElement: (key) => sessionRefs.current.get(key),
        onMoveRequest: (request) => {
            holdTarget(request);
            onMoveRequest(request);
        },
        onDraggingChange,
    });
    const { hiddenResult, registerChip } = usePendingCardFocus({
        pendingFocusId,
        calendar,
        phone,
        view,
        columnPx,
        cardRefs: roving.cardRefs,
        onPendingFocus,
    });

    function registerSession(key: string) {
        return (element: HTMLDivElement | null) => {
            if (element === null) {
                sessionRefs.current.delete(key);
            } else {
                sessionRefs.current.set(key, element);
            }
        };
    }

    return (
        <DndContext {...drag.contextProps}>
            <Card
                data-test="calendar-frame"
                role="region"
                aria-label={CALENDAR_TEXT.calendarLabel}
                // Selama drag panah milik sensor drag (design/06-accessibility.md §Kalender asisten).
                onKeyDown={(event) => {
                    if (drag.state === null) {
                        roving.onKeyDown(event);
                    }
                }}
                onFocus={roving.onFocus}
                // `isolate`: z-index sumbu/bubble tidak keluar dari bingkai dan tidak menimpa top bar (z-20) saat halaman digulir (N3).
                className="isolate gap-0 overflow-x-auto p-0 exact-glyphs md:p-0"
            >
                <div
                    className={cn(
                        'flex',
                        // Ponsel Hari: sumbu + kolom selebar bingkai, bingkai tidak bergulir (D-319 (7), V5 B5).
                        phone && view === 'day' ? 'w-full' : 'w-max min-w-full',
                    )}
                >
                    <HourAxis
                        axis={axis}
                        timezone={calendar.timezone}
                        now={showNow ? now : null}
                    />
                    {columns.map((column, columnIndex) => (
                        <CalendarGridColumn
                            key={column.key}
                            column={column}
                            view={view}
                            today={calendar.today}
                            axis={axis}
                            nowMinute={showNow ? now.minute : null}
                            widthClass={columnWidthClass(view, phone)}
                            onWidth={columnIndex === 0 ? setColumnPx : null}
                            fitContext={fitContext}
                            dragState={drag.state}
                            held={held}
                            movingAppointmentId={movingAppointmentId}
                            blockProps={{
                                phone,
                                axisTimezone: calendar.timezone,
                                openAppointmentId,
                                newAppointmentIds,
                                activeCardKey: roving.activeKey,
                                dragSourceId:
                                    drag.state?.appointment.id ??
                                    movingAppointmentId ??
                                    null,
                                registerCard: roving.registerCard,
                                registerSession,
                                registerChip,
                                onOpenAppointment,
                                onOpenWalkIn,
                                onOpenSessionList,
                                onReject,
                                onApprove,
                            }}
                        />
                    ))}
                </div>
            </Card>
            <p
                data-test="calendar-hidden-result-live"
                aria-live="polite"
                className="sr-only"
            >
                {hiddenResult}
            </p>
            <DragOverlay dropAnimation={drag.dropAnimation}>
                {drag.state !== null && <DragGhost state={drag.state} />}
            </DragOverlay>
        </DndContext>
    );
}
