import {
    KeyboardSensor,
    MouseSensor,
    pointerWithin,
    TouchSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type {
    Announcements,
    DndContextProps,
    DragMoveEvent,
    DragStartEvent,
    DropAnimation,
    KeyboardCoordinateGetter,
} from '@dnd-kit/core';
import { useEffect, useRef, useState } from 'react';
import {
    dropDurationMs,
    dropEasing,
    dropIntent,
    initialPosition,
    isSameSession,
    isValidTarget,
    nextKeyboardState,
    othersInSource,
} from '@/components/assistant-calendar/calendar-drag';
import type {
    DragState,
    DragTarget,
} from '@/components/assistant-calendar/calendar-drag';
import {
    CALENDAR_TEXT,
    dragCancelText,
    dragForbiddenText,
    dragPickedText,
    dragPositionText,
    dragSessionText,
} from '@/components/assistant-calendar/calendar-text';
import { formatSessionTime } from '@/components/sessions/session-options';
import type {
    CalendarAppointment,
    CalendarColumn,
    CalendarSession,
    MoveIntent,
} from '@/types/assistant-calendar';

/** Tombol keyboard drag eksplisit (domains/08-assistant-calendar/ui-calendar-grid.md §3.6, design/06-accessibility.md §Kalender asisten, D-316 (f)); bawaan `@dnd-kit` juga memulai dengan Enter. */
export const KEYBOARD_CODES = {
    start: ['Space'],
    end: ['Space', 'Enter'],
    cancel: ['Escape', 'Tab'],
};

const TABBABLE =
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/** Permintaan pindah saat kotak dilepas di tujuan sah: halaman membuka `MoveAppointmentDialog` (`source = 'drag'`). */
export type MoveDropRequest = {
    appointment: CalendarAppointment;
    session: CalendarSession;
    intent: MoveIntent;
    trigger: HTMLElement | null;
};

type CalendarDragOptions = {
    columns: CalendarColumn[];
    /** Id kotak berantrean yang tampil di pita (urut tampil). */
    visibleQueuedIds: (target: DragTarget) => number[];
    cardElement: (key: string) => HTMLElement | undefined;
    sessionElement: (key: string) => HTMLElement | undefined;
    onMoveRequest: (request: MoveDropRequest) => void;
    /** `true` selama drag aktif: halaman menjeda reload kalender (D-316 (7)). */
    onDraggingChange: (dragging: boolean) => void;
};

function rangeOf(session: CalendarSession): string {
    return formatSessionTime(session);
}

/** Teks pengumuman posisi/tujuan saat ini (domains/08-assistant-calendar/ui.md §4 "Drag: pengumuman"); null bila tidak ada yang diumumkan. */
function overText(state: DragState): string | null {
    const { over } = state;

    if (over === null) {
        return null;
    }

    if (!isValidTarget(state, over)) {
        const reason = over.session.move_target.reason;

        return reason ? dragForbiddenText(rangeOf(over.session), reason) : null;
    }

    return isSameSession(state, over)
        ? dragPositionText(state.position + 1, rangeOf(over.session))
        : dragSessionText(
              rangeOf(over.session),
              over.session.doctor_name,
              over.session.remaining_capacity,
          );
}

function clientY(event: Event | null): number | null {
    if (event instanceof MouseEvent) {
        return event.clientY;
    }

    if (typeof TouchEvent !== 'undefined' && event instanceof TouchEvent) {
        return event.touches[0]?.clientY ?? null;
    }

    return null;
}

/** Tombol yang ditahan penyangga: tombol drag eksplisit dan panah (atas/bawah = urutan, kiri/kanan = sesi). */
const BUFFERED_CODES = new Set([
    ...KEYBOARD_CODES.start,
    ...KEYBOARD_CODES.end,
    ...KEYBOARD_CODES.cancel,
    'ArrowUp',
    'ArrowDown',
    'ArrowLeft',
    'ArrowRight',
]);

/**
 * Sensor keyboard `@dnd-kit` baru memasang pendengar dokumennya lewat `setTimeout(0)` setelah drag dimulai. Tombol yang
 * ditekan dalam jeda itu (panah, Tab, Enter tepat setelah Spasi) akan hilang atau dijalankan bawaan peramban (BR2 F4).
 * Penyangga ini menahan tombol drag di fase tangkap lalu mengirim ulang ke elemen aktif (merambat ke dokumen, tempat
 * sensor mendengar) setelah sensor siap. Pengerasan R2b S1: tombol dengan pengubah (Ctrl/Meta/Alt) dan tombol lain tidak
 * ditahan; antrean dibuang bila drag sudah tidak aktif saat dikirim ulang (mis. dibatalkan `resize`), sehingga Spasi yang
 * dikirim ulang tidak bisa memulai drag baru (selama drag aktif aktivator `@dnd-kit` menolak aktivasi baru). Catatan:
 * pengiriman langsung ke `document` (saran R2b (a)) dicoba dan menggagalkan Browser test v1 saat berkas V2 berjalan lebih
 * dulu dalam satu proses (bisect K2 putaran perbaikan 2), jadi tidak dipakai.
 */
function bufferEarlyKeys(isActive: () => boolean): void {
    const queued: KeyboardEvent[] = [];

    function hold(event: KeyboardEvent): void {
        if (
            !BUFFERED_CODES.has(event.code) ||
            event.ctrlKey ||
            event.metaKey ||
            event.altKey
        ) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        queued.push(event);
    }

    document.addEventListener('keydown', hold, true);

    // Dua putaran: setTimeout sensor dijadwalkan sesudah onDragStart, jadi pengiriman ulang harus menunggu sesudahnya.
    setTimeout(() =>
        setTimeout(() => {
            document.removeEventListener('keydown', hold, true);

            if (!isActive()) {
                return;
            }

            for (const event of queued) {
                (document.activeElement ?? document.body).dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key: event.key,
                        code: event.code,
                        shiftKey: event.shiftKey,
                        bubbles: true,
                        cancelable: true,
                    }),
                );
            }
        }),
    );
}

function focusNextTabbable(from: HTMLElement, backwards: boolean): void {
    const all = [...document.querySelectorAll<HTMLElement>(TABBABLE)];
    const index = all.indexOf(from);
    const next = all[index + (backwards ? -1 : 1)];

    next?.focus();
}

/**
 * Drag kotak janji temu (domains/08-assistant-calendar/ui-calendar-grid.md §3.6, D-316, D-317): sensor mouse (≥4px), sentuh (tekan-tahan 250ms, toleransi 5px),
 * dan keyboard (Spasi/panah/Enter/Esc/Tab). Keadaan drag adalah model sendiri (bukan geometri `@dnd-kit` saja) agar
 * keyboard bisa melompat antar-pita sah dan urutan; pointer mengisi model dari pita di bawah pointer.
 */
export function useCalendarDrag({
    columns,
    visibleQueuedIds,
    cardElement,
    sessionElement,
    onMoveRequest,
    onDraggingChange,
}: CalendarDragOptions) {
    const [state, setState] = useState<DragState | null>(null);
    const stateRef = useRef<DragState | null>(null);
    // Keadaan terakhir untuk pengumuman lepas/batal (dipanggil `@dnd-kit` setelah keadaan dikosongkan).
    const lastRef = useRef<DragState | null>(null);
    const announcedRef = useRef<string | null>(null);
    const lastKeyRef = useRef<{ code: string; shift: boolean } | null>(null);

    function update(next: DragState | null): void {
        stateRef.current = next;

        if (next !== null) {
            lastRef.current = next;
        }

        setState(next);
    }

    useEffect(() => {
        if (state === null) {
            return;
        }

        function remember(event: KeyboardEvent): void {
            lastKeyRef.current = { code: event.code, shift: event.shiftKey };
        }

        document.addEventListener('keydown', remember, true);

        return () => document.removeEventListener('keydown', remember, true);
    }, [state]);

    function elementFor(next: DragState): HTMLElement | undefined {
        const over = next.over ?? next.source;

        if (!isSameSession(next, over)) {
            return sessionElement(`${over.columnKey}:${over.session.id}`);
        }

        const others = othersInSource(next).map(
            (appointment) => appointment.id,
        );
        const id = others[next.position] ?? others[others.length - 1];

        return id === undefined
            ? undefined
            : cardElement(`${over.columnKey}:${id}`);
    }

    const coordinateGetter: KeyboardCoordinateGetter = (
        event,
        { currentCoordinates },
    ) => {
        const current = stateRef.current;

        if (current === null) {
            return undefined;
        }

        const next = nextKeyboardState(
            current,
            event.code,
            columns,
            visibleQueuedIds(current.source).length,
        );

        if (next === null) {
            // Panah tanpa perubahan tetap ditahan agar halaman tidak menggulir.
            return event.code.startsWith('Arrow')
                ? currentCoordinates
                : undefined;
        }

        update(next);

        const rect = elementFor(next)?.getBoundingClientRect();

        return rect === undefined
            ? currentCoordinates
            : { x: rect.left, y: rect.top };
    };

    const sensors = useSensors(
        useSensor(MouseSensor, { activationConstraint: { distance: 4 } }),
        useSensor(TouchSensor, {
            activationConstraint: { delay: 250, tolerance: 5 },
        }),
        useSensor(KeyboardSensor, {
            keyboardCodes: KEYBOARD_CODES,
            coordinateGetter,
        }),
    );

    function onDragStart({ active, activatorEvent }: DragStartEvent): void {
        const source = active.data.current as DragTarget | undefined;
        const id = Number(String(active.id).split(':').pop());
        const appointment = source?.session.appointments.find(
            (candidate) => candidate.id === id,
        );

        if (source === undefined || appointment === undefined) {
            return;
        }

        announcedRef.current = null;
        lastKeyRef.current = null;

        if (activatorEvent instanceof KeyboardEvent) {
            bufferEarlyKeys(() => stateRef.current !== null);
        }

        update({
            appointment,
            source,
            over: source,
            position: initialPosition(source.session, id),
            keyboard: activatorEvent instanceof KeyboardEvent,
        });
        onDraggingChange(true);
    }

    function onDragMove({ over, delta, activatorEvent }: DragMoveEvent): void {
        const current = stateRef.current;

        if (current === null || current.keyboard) {
            return;
        }

        const target = (over?.data.current as DragTarget | undefined) ?? null;
        const startY = clientY(activatorEvent);
        let { position } = current;

        if (
            target !== null &&
            isSameSession(current, target) &&
            startY !== null
        ) {
            const pointerY = startY + delta.y;

            position = visibleQueuedIds(target)
                .filter((id) => id !== current.appointment.id)
                .filter((id) => {
                    const rect = cardElement(
                        `${target.columnKey}:${id}`,
                    )?.getBoundingClientRect();

                    return (
                        rect !== undefined &&
                        rect.top + rect.height / 2 < pointerY
                    );
                }).length;
        }

        update({ ...current, over: target, position });
    }

    function finish(): DragState | null {
        const current = stateRef.current;

        update(null);

        return current;
    }

    function onDragEnd(): void {
        const current = finish();
        const intent = current === null ? null : dropIntent(current);

        // Drag selesai: selalu kembalikan `dragging` (R2/V5 B1). Selama dialog Pindahkan terbuka, halaman tetap menjeda
        // polling lewat keadaan dialognya sendiri.
        onDraggingChange(false);

        if (current === null || intent === null) {
            return;
        }

        onMoveRequest({
            appointment: current.appointment,
            session: current.source.session,
            intent,
            trigger:
                cardElement(
                    `${current.source.columnKey}:${current.appointment.id}`,
                ) ?? null,
        });
    }

    function onDragCancel(): void {
        const current = finish();
        const lastKey = lastKeyRef.current;

        onDraggingChange(false);

        // Tab membatalkan lalu fokus berpindah normal (design/06-accessibility.md §Kalender asisten); sensor menahan Tab, jadi fokus dipindah di sini.
        if (current !== null && lastKey?.code === 'Tab') {
            const card = cardElement(
                `${current.source.columnKey}:${current.appointment.id}`,
            );

            if (card !== undefined) {
                focusNextTabbable(card, lastKey.shift);
            }
        }
    }

    function announceOnce(text: string | null): string | undefined {
        if (text === null || text === announcedRef.current) {
            return undefined;
        }

        announcedRef.current = text;

        return text;
    }

    const announcements: Announcements = {
        onDragStart: () => {
            const current = stateRef.current;

            return current === null
                ? undefined
                : (announcedRef.current = dragPickedText(
                      current.appointment.patient_name,
                      rangeOf(current.source.session),
                      current.position + 1,
                  ));
        },
        onDragMove: () =>
            stateRef.current === null
                ? undefined
                : announceOnce(overText(stateRef.current)),
        onDragOver: () =>
            stateRef.current === null
                ? undefined
                : announceOnce(overText(stateRef.current)),
        onDragEnd: () => {
            const last = lastRef.current;

            if (last === null) {
                return undefined;
            }

            return dropIntent(last) === null
                ? dragCancelText(
                      last.appointment.patient_name,
                      rangeOf(last.source.session),
                  )
                : CALENDAR_TEXT.dragDropped;
        },
        onDragCancel: () => {
            const last = lastRef.current;

            return last === null
                ? undefined
                : dragCancelText(
                      last.appointment.patient_name,
                      rangeOf(last.source.session),
                  );
        },
    };

    const dropAnimation: DropAnimation | null =
        state !== null && dropIntent(state) !== null
            ? null
            : { duration: dropDurationMs(), easing: dropEasing() };

    const contextProps: DndContextProps = {
        sensors,
        collisionDetection: pointerWithin,
        onDragStart,
        onDragMove,
        onDragEnd,
        onDragCancel,
        accessibility: {
            announcements,
            screenReaderInstructions: {
                draggable: CALENDAR_TEXT.dragInstructions,
            },
            restoreFocus: false,
        },
    };

    return { state, contextProps, dropAnimation };
}
