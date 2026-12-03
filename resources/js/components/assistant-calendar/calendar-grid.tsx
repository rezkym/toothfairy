import { DndContext, DragOverlay } from '@dnd-kit/core';
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import { ColumnGaps } from '@/components/assistant-calendar/column-gaps';
import { ColumnHeader } from '@/components/assistant-calendar/column-header';
import {
    isEmptySession,
    isSameSession,
    isValidTarget,
    othersInSource,
    sessionBoxes,
    sortedSessions,
} from '@/components/assistant-calendar/calendar-drag';
import type {
    DragState,
    DragTarget,
} from '@/components/assistant-calendar/calendar-drag';
import {
    assignLanes,
    axisStyle,
    boxNeeds,
    columnGaps,
    dayAxis,
    fitSessionBoxes,
    sessionHeightPx,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import type { SessionWidth } from '@/components/assistant-calendar/calendar-geometry';
import {
    CALENDAR_TEXT,
    hiddenResultText,
} from '@/components/assistant-calendar/calendar-text';
import { formatSessionTime } from '@/components/sessions/session-options';
import { DragGhost } from '@/components/assistant-calendar/drag-ghost';
import { HourAxis } from '@/components/assistant-calendar/hour-axis';
import {
    MAX_LANES,
    SessionBlock,
} from '@/components/assistant-calendar/session-block';
import { sideLabelText } from '@/components/assistant-calendar/session-block-view';
import type { InsertMark } from '@/components/assistant-calendar/session-block';
import { useCalendarDrag } from '@/components/assistant-calendar/use-calendar-drag';
import type { MoveDropRequest } from '@/components/assistant-calendar/use-calendar-drag';
import { useNowTime } from '@/components/assistant-calendar/use-now-time';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import { Card } from '@/components/ui/card';
import { useIsPhone } from '@/hooks/use-is-phone';
import { cn } from '@/lib/utils';
import type {
    AssistantCalendar,
    CalendarColumn,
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
    /** Setujui cepat selesai: kalender dimuat ulang. */
    onChanged: () => void;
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

// Lebar minimum kolom: Hari `min-w-64`, Minggu `min-w-36` (BR2 F3: 7 kolom + sumbu muat di bingkai 1440).
const MIN_COLUMN_PX = { day: 256, week: 144 } as const;
const TINY_BOX_PX = 120;

/**
 * Varian kotak menurut lebar lajur (design/04 §14.5 "Sempit"): lebar minimum kolom (`min-w-64` Hari, `min-w-36` Week) ÷
 * banyak lajur; < 120px = nomor + inisial. Tafsiran deterministik (tanpa container query), disetujui orchestrator.
 */
function boxVariant(view: CalendarView, lanes: number): BoxVariant {
    if (MIN_COLUMN_PX[view] / lanes < TINY_BOX_PX) {
        return 'tiny';
    }

    return view === 'week' || lanes > 1 ? 'narrow' : 'full';
}

/**
 * Konteks aturan muat yang sama untuk grid (roving tabindex, drag, "+N") dan `SessionBlock` (D-375): perangkat, tampilan,
 * lebar kolom terukur (null sebelum diukur), dan zona sumbu (teks label kiri).
 */
type FitContext = {
    phone: boolean;
    view: CalendarView;
    columnPx: number | null;
    axisTimezone: string;
};

/** Banyak lajur sesi SAAT DIAM: dari sesi yang tampil saat diam (D-329), bukan pita samar drag. */
function restLanes(column: CalendarColumn, session: CalendarSession): number {
    const entry = assignLanes(
        column.sessions.filter((candidate) => !isEmptySession(candidate)),
    ).find((candidate) => candidate.session.id === session.id);

    return Math.min(entry?.lanes ?? 1, MAX_LANES);
}

/**
 * Masukan aturan muat satu sesi SAAT DIAM (D-372, D-375): kolom sempit (Week, atau Hari dengan sesi tampil lain yang
 * beririsan) dan lebar lajur (kolom ÷ lajur). Dihitung dari keadaan diam agar kotak tidak hilang/muncul saat drag menambah
 * pita samar.
 */
function sessionFitLayout(
    context: FitContext,
    column: CalendarColumn,
    session: CalendarSession,
): { narrow: boolean; width: SessionWidth | null } {
    const lanes = restLanes(column, session);

    return {
        narrow: context.view === 'week' || lanes > 1,
        width:
            context.columnPx === null
                ? null
                : {
                      lanePx: context.columnPx / lanes,
                      sideLabel: sideLabelText(session, context.axisTimezone),
                      // Sama dengan `compact` tombol teks di `SessionBlock` (R4 no. 12, D-373).
                      compact:
                          boxVariant(context.view, lanes) !== 'full' ||
                          context.phone,
                      showStatus: boxVariant(context.view, lanes) === 'full',
                      boxes: sessionBoxes(session).map(boxNeeds),
                      pending: session.pending_appointments.length,
                  },
    };
}

/** Kotak yang tampil di pita menurut aturan muat (urutan tampil), dipakai roving tabindex dan drag. */
function visibleBoxIds(
    session: CalendarSession,
    context: FitContext,
    column: CalendarColumn,
): number[] {
    const boxes = sessionBoxes(session);
    const layout = sessionFitLayout(context, column, session);
    const fit = fitSessionBoxes(
        sessionHeightPx(session.end_minute - session.start_minute),
        boxes.length,
        session.walk_in.available,
        context.phone,
        layout.narrow,
        layout.width,
    );

    return boxes.slice(0, fit.visibleCount).map((box) => box.id);
}

type HiddenBox = {
    key: string;
    session: CalendarSession;
    patientName: string;
    hiddenCount: number;
};

/** Kotak yang ada di sesi tetapi tersembunyi di chip "+N" (OQ-73); null bila tidak ditemukan atau tampak. */
function findHiddenBox(
    columns: CalendarColumn[],
    appointmentId: number,
    context: FitContext,
): HiddenBox | null {
    for (const column of columns) {
        for (const session of column.sessions) {
            const boxes = sessionBoxes(session);
            const box = boxes.find(
                (candidate) => candidate.id === appointmentId,
            );
            const visible = visibleBoxIds(session, context, column);

            if (box !== undefined && !visible.includes(box.id)) {
                return {
                    key: `${column.key}:${session.id}`,
                    session,
                    patientName: box.patient_name,
                    hiddenCount: boxes.length - visible.length,
                };
            }
        }
    }

    return null;
}

/** Kunci kotak unik per kolom: sesi lintas tengah malam di Week memuat pendaftaran yang sama di dua kolom. */
function cardKeys(column: CalendarColumn, context: FitContext): string[] {
    return sortedSessions(column).flatMap((session) =>
        visibleBoxIds(session, context, column).map(
            (id) => `${column.key}:${id}`,
        ),
    );
}

/** Garis jam halus 1px `--border`; garis setengah jam dibuang (D-361). */
const HOUR_LINES =
    'h-(--calendar-hour-height) border-t border-border first:border-t-0';

/** Garis sisip di pita asal: sebelum kotak pada posisi baru, atau sesudah kotak tampil terakhir. */
function insertMarkFor(
    drag: DragState | null,
    visible: number[],
): InsertMark | null {
    if (
        drag === null ||
        drag.over === null ||
        !isSameSession(drag, drag.over) ||
        !isValidTarget(drag, drag.over)
    ) {
        return null;
    }

    const others = othersInSource(drag)
        .map((appointment) => appointment.id)
        .filter((id) => visible.includes(id));
    const before = others[drag.position];

    if (before !== undefined) {
        return { id: before, edge: 'before' };
    }

    const last = others[others.length - 1];

    return last === undefined ? null : { id: last, edge: 'after' };
}

/**
 * Pita tujuan yang dilepas di sesi kosong: tetap tampil samar selama dialog Pindahkan untuk pendaftaran itu terbuka, dan
 * setelah pindah sesi sukses (`settled`) sampai kalender baru tiba, agar pita tidak berkedip (D-329).
 */
type HeldTarget = {
    appointmentId: number;
    sessionId: number;
    settled: boolean;
};

/**
 * Sesi kosong yang digambar (D-328): saat drag hanya tujuan sah (pita samar), dan tujuan yang baru dilepas selama dialog
 * Pindahkan pendaftaran itu terbuka. Sesi kosong lain tidak digambar.
 */
function showsEmptySession(
    drag: DragState | null,
    target: DragTarget,
    held: HeldTarget | null,
    movingAppointmentId: number | null,
): boolean {
    if (drag !== null) {
        return isValidTarget(drag, target);
    }

    return (
        held !== null &&
        (held.settled || held.appointmentId === movingAppointmentId) &&
        held.sessionId === target.session.id
    );
}

function isDropTarget(drag: DragState | null, target: DragTarget): boolean {
    return (
        drag !== null &&
        drag.over !== null &&
        drag.over.columnKey === target.columnKey &&
        drag.over.session.id === target.session.id &&
        !isSameSession(drag, target) &&
        isValidTarget(drag, target)
    );
}

/**
 * Bingkai kalender (design/04 §14.3–§14.8, §14.11): satu-satunya kontainer gulir mendatar, sumbu jam menempel di kiri, skala
 * tetap 80px/jam. Kolom = dokter (Day) atau hari (Week). Satu kotak dalam urutan Tab (roving tabindex, design/07 §5): panah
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
    onChanged,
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
    const cardRefs = useRef(new Map<string, HTMLButtonElement>());
    const sessionRefs = useRef(new Map<string, HTMLDivElement>());
    const chipRefs = useRef(new Map<string, HTMLButtonElement>());
    // OQ-73: pengumuman saat kotak hasil tersembunyi di "+N" (fokus dipindah ke chip).
    const [hiddenResult, setHiddenResult] = useState('');
    // Lebar kolom terukur (D-375): masuk aturan muat agar nama kotak ≥ NAME_MIN_PX di lebar mana pun.
    const [columnPx, setColumnPx] = useState<number | null>(null);
    const fitContext: FitContext = {
        phone,
        view,
        columnPx,
        axisTimezone: calendar.timezone,
    };
    const keysByColumn = columns.map((column) => cardKeys(column, fitContext));
    const allKeys = keysByColumn.flat();
    const [focusedKey, setFocusedKey] = useState<string | null>(null);
    const [held, setHeld] = useState<HeldTarget | null>(null);
    const [previousMoving, setPreviousMoving] = useState(movingAppointmentId);

    // Dialog Pindahkan ditutup. Batal: pita tujuan samar dilepas seketika. Sukses: halaman menyetel `pendingFocusId` (kotak
    // pengganti menunggu reload) pada render yang sama, jadi pita ditahan sampai kalender baru tiba (D-329, tanpa kedip).
    if (previousMoving !== movingAppointmentId) {
        setPreviousMoving(movingAppointmentId);

        if (movingAppointmentId === null) {
            setHeld(
                held !== null && pendingFocusId !== null
                    ? { ...held, settled: true }
                    : null,
            );
        }
    }

    // Kalender baru sudah tiba dan kotak pengganti difokus (`pendingFocusId` kembali null): penahanan selesai.
    if (held?.settled === true && pendingFocusId === null) {
        setHeld(null);
    }

    const activeKey =
        focusedKey !== null && allKeys.includes(focusedKey)
            ? focusedKey
            : (allKeys[0] ?? null);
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
        cardElement: (key) => cardRefs.current.get(key),
        sessionElement: (key) => sessionRefs.current.get(key),
        onMoveRequest: (request) => {
            setHeld(
                request.intent.kind === 'reschedule'
                    ? {
                          appointmentId: request.appointment.id,
                          sessionId: request.intent.target_session_id,
                          settled: false,
                      }
                    : null,
            );
            onMoveRequest(request);
        },
        onDraggingChange,
    });
    const dragSourceId =
        drag.state?.appointment.id ?? movingAppointmentId ?? null;
    const columnWidth = columnWidthClass(view, phone);

    useEffect(() => {
        if (pendingFocusId === null) {
            return;
        }

        for (const [key, card] of cardRefs.current) {
            if (key.endsWith(`:${pendingFocusId}`)) {
                setHiddenResult('');
                onPendingFocus(card);

                return;
            }
        }

        // OQ-73: kotak hasil tersembunyi di "+N" → fokus ke chip pitanya + pengumuman.
        const hidden = findHiddenBox(columns, pendingFocusId, {
            phone,
            view,
            columnPx,
            axisTimezone: calendar.timezone,
        });
        const chip =
            hidden === null ? undefined : chipRefs.current.get(hidden.key);

        if (hidden !== null && chip !== undefined) {
            setHiddenResult(
                hiddenResultText(
                    hidden.patientName,
                    hidden.hiddenCount,
                    formatSessionTime(hidden.session),
                ),
            );
            onPendingFocus(chip);
        }
    }, [
        pendingFocusId,
        calendar,
        onPendingFocus,
        columns,
        phone,
        view,
        columnPx,
    ]);

    function registerCard(key: string) {
        return (element: HTMLButtonElement | null) => {
            if (element === null) {
                cardRefs.current.delete(key);
            } else {
                cardRefs.current.set(key, element);
            }
        };
    }

    function registerChip(key: string) {
        return (element: HTMLButtonElement | null) => {
            if (element === null) {
                chipRefs.current.delete(key);
            } else {
                chipRefs.current.set(key, element);
            }
        };
    }

    function registerSession(key: string) {
        return (element: HTMLDivElement | null) => {
            if (element === null) {
                sessionRefs.current.delete(key);
            } else {
                sessionRefs.current.set(key, element);
            }
        };
    }

    function keyOf(element: EventTarget): string | null {
        for (const [key, card] of cardRefs.current) {
            if (card === element) {
                return key;
            }
        }

        return null;
    }

    function moveFocus(key: string): void {
        cardRefs.current.get(key)?.focus();
        setFocusedKey(key);
    }

    function targetKey(
        pressed: string,
        columnIndex: number,
        index: number,
    ): string | null {
        const keys = keysByColumn[columnIndex];

        switch (pressed) {
            case 'ArrowDown':
                return keys[Math.min(index + 1, keys.length - 1)];
            case 'ArrowUp':
                return keys[Math.max(index - 1, 0)];
            case 'Home':
                return keys[0];
            case 'End':
                return keys[keys.length - 1];
            case 'ArrowRight':
            case 'ArrowLeft': {
                const step = pressed === 'ArrowRight' ? 1 : -1;
                let position = columnIndex + step;

                // Kolom tanpa kotak dilewati; kotak terdekat = indeks sama, dibatasi panjang kolom tujuan.
                while (
                    position >= 0 &&
                    position < keysByColumn.length &&
                    keysByColumn[position].length === 0
                ) {
                    position += step;
                }

                const candidate = keysByColumn[position];

                return candidate === undefined
                    ? null
                    : candidate[Math.min(index, candidate.length - 1)];
            }
            default:
                return null;
        }
    }

    function onKeyDown(event: KeyboardEvent<HTMLElement>): void {
        const key = keyOf(event.target);

        if (key === null || drag.state !== null) {
            return;
        }

        const columnIndex = keysByColumn.findIndex((keys) =>
            keys.includes(key),
        );
        const target = targetKey(
            event.key,
            columnIndex,
            keysByColumn[columnIndex].indexOf(key),
        );

        if (target !== null) {
            event.preventDefault();
            moveFocus(target);
        }
    }

    return (
        <DndContext {...drag.contextProps}>
            <Card
                data-test="calendar-frame"
                role="region"
                aria-label={CALENDAR_TEXT.calendarLabel}
                onKeyDown={onKeyDown}
                onFocus={(event) => {
                    const key = keyOf(event.target);

                    if (key !== null) {
                        setFocusedKey(key);
                    }
                }}
                // `isolate`: z-index sumbu/bubble tidak keluar dari bingkai dan tidak menimpa top bar (z-20) saat halaman digulir (N3).
                className="isolate gap-0 overflow-x-auto p-0 md:p-0"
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
                        <div
                            key={column.key}
                            className={cn(
                                'flex-1 border-l border-border first:border-l-0',
                                columnWidth,
                            )}
                        >
                            <ColumnHeader
                                column={column}
                                view={view}
                                today={calendar.today}
                            />
                            <div
                                data-test={`calendar-column-${column.key}`}
                                style={axisStyle(axis)}
                                className="relative h-(--slot-height)"
                            >
                                {Array.from(
                                    { length: axis.end_hour - axis.start_hour },
                                    (_, hour) => (
                                        <div
                                            key={hour}
                                            className={HOUR_LINES}
                                        />
                                    ),
                                )}
                                <ColumnGaps
                                    gaps={columnGaps(column, axis)}
                                    axisStartHour={axis.start_hour}
                                />
                                {showNow && (
                                    <div
                                        data-test="calendar-now-line"
                                        aria-hidden="true"
                                        style={slotStyle(
                                            now.minute,
                                            now.minute,
                                            axis.start_hour,
                                        )}
                                        // Garis sekarang 1px (D-369) digambar SEBELUM sesi: kotak opak menutupnya tanpa z-index,
                                        // jadi teks status tidak tampak tercoret; garis tetap melintas di sela kotak dan ruang kosong.
                                        className="pointer-events-none absolute inset-x-0 top-(--slot-top) h-px -translate-y-1/2 bg-now-line"
                                    />
                                )}
                                {/* Sesi 2px dari pembatas kolom + lajur `px-0.5` = kotak 4px dari pembatas dan antar-lajur (D-361). */}
                                <div
                                    // Kolom pertama diukur (semua kolom selebar sama): lebar lajur untuk aturan muat (D-375).
                                    ref={
                                        columnIndex === 0
                                            ? (element) =>
                                                  observeWidth(
                                                      element,
                                                      setColumnPx,
                                                  )
                                            : undefined
                                    }
                                    className="absolute inset-x-0.5 inset-y-0"
                                >
                                    {/* Lajur hanya dari pita yang dirender (D-329): saat diam sesi kosong tersembunyi tidak menyita lajur;
                                        saat drag pita samar ikut berbagi lajur. */}
                                    {assignLanes(
                                        column.sessions.filter(
                                            (session) =>
                                                !isEmptySession(session) ||
                                                showsEmptySession(
                                                    drag.state,
                                                    {
                                                        columnKey: column.key,
                                                        session,
                                                    },
                                                    held,
                                                    movingAppointmentId,
                                                ),
                                        ),
                                    ).map(({ session, lane, lanes }) => {
                                        const empty = isEmptySession(session);

                                        return (
                                            <SessionBlock
                                                key={session.id}
                                                session={session}
                                                lane={lane}
                                                lanes={lanes}
                                                axisStartHour={axis.start_hour}
                                                emptyTarget={empty}
                                                variant={boxVariant(
                                                    view,
                                                    lanes,
                                                )}
                                                layout={sessionFitLayout(
                                                    fitContext,
                                                    column,
                                                    session,
                                                )}
                                                phone={phone}
                                                columnKey={column.key}
                                                axisTimezone={calendar.timezone}
                                                openAppointmentId={
                                                    openAppointmentId
                                                }
                                                newAppointmentIds={
                                                    newAppointmentIds
                                                }
                                                activeCardKey={activeKey}
                                                dragSourceId={dragSourceId}
                                                isDropTarget={isDropTarget(
                                                    drag.state,
                                                    {
                                                        columnKey: column.key,
                                                        session,
                                                    },
                                                )}
                                                insertMark={
                                                    drag.state?.source
                                                        .columnKey ===
                                                    column.key
                                                        ? insertMarkFor(
                                                              drag.state,
                                                              visibleBoxIds(
                                                                  session,
                                                                  fitContext,
                                                                  column,
                                                              ),
                                                          )
                                                        : null
                                                }
                                                registerCard={registerCard}
                                                registerSession={
                                                    registerSession
                                                }
                                                registerChip={registerChip}
                                                onOpenAppointment={
                                                    onOpenAppointment
                                                }
                                                onOpenWalkIn={onOpenWalkIn}
                                                onOpenSessionList={
                                                    onOpenSessionList
                                                }
                                                onReject={onReject}
                                                onChanged={onChanged}
                                            />
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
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

/**
 * Mengukur lebar elemen seketika saat terpasang lalu mengamatinya (ResizeObserver, dibulatkan ke px) dan mengembalikan
 * pembersih ref React 19. Tanpa ResizeObserver (jsdom) lebar tetap `null`: hanya aturan tinggi yang berlaku.
 */
function observeWidth(
    element: HTMLDivElement | null,
    onWidth: (width: number) => void,
): (() => void) | undefined {
    if (element === null || typeof ResizeObserver === 'undefined') {
        return undefined;
    }

    // Ukur seketika saat terpasang (ref dipanggil di fase commit; pembaruan state di sana diproses sebelum paint), agar bingkai
    // pertama sudah memakai aturan lebar (K4 putaran 5; callback ResizeObserver bisa datang sesudah bingkai pertama).
    const initial = Math.round(element.getBoundingClientRect().width);

    if (initial > 0) {
        onWidth(initial);
    }

    const observer = new ResizeObserver((entries) => {
        const width = Math.round(entries[0]?.contentRect.width ?? 0);

        if (width > 0) {
            onWidth(width);
        }
    });

    observer.observe(element);

    return () => observer.disconnect();
}

/** Lebar minimum kolom (design/02 §7.4); ponsel Hari = satu dokter selebar bingkai (design/04 §14.9, D-319 (7)). */
function columnWidthClass(view: CalendarView, phone: boolean): string {
    if (view === 'week') {
        return 'min-w-36';
    }

    return phone ? 'min-w-0' : 'min-w-64';
}
