import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent, Ref } from 'react';
import { ColumnGaps } from '@/components/assistant-calendar/column-gaps';
import { ColumnHeader } from '@/components/assistant-calendar/column-header';
import {
    assignLanes,
    axisStyle,
    columnGaps,
    hourHeightStyle,
    shortestSessionMinutes,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { HourAxis } from '@/components/assistant-calendar/hour-axis';
import {
    SessionBlock,
    sortedAppointments,
} from '@/components/assistant-calendar/session-block';
import { useNowTime } from '@/components/assistant-calendar/use-now-time';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import type {
    AssistantCalendar,
    CalendarColumn,
    CalendarPanelsOpeners,
    CalendarView,
} from '@/types/assistant-calendar';

type CalendarGridProps = {
    calendar: AssistantCalendar;
    view: CalendarView;
    /** Panel detail pendaftaran yang sedang terbuka (kartu ber-`aria-expanded`). */
    openAppointmentId: number | null;
    newAppointmentIds: ReadonlySet<number>;
    onOpenAppointment: CalendarPanelsOpeners['openAppointment'];
    onOpenWalkIn: CalendarPanelsOpeners['openWalkIn'];
    /** Pendaftaran yang kartunya harus difokus begitu muncul (hasil walk-in, N2); null = tidak ada. */
    pendingFocusId: number | null;
    /** Kartu `pendingFocusId` sudah ada di DOM: pemanggil memfokuskan atau menjadikannya pemicu. */
    onPendingFocus: (card: HTMLElement) => void;
};

/** Kunci kartu unik per kolom: sesi lintas tengah malam di Week memuat pendaftaran yang sama di dua kolom. */
function cardKeys(column: CalendarColumn): string[] {
    return [...column.sessions]
        .sort((a, b) => a.start_minute - b.start_minute || a.id - b.id)
        .flatMap((session) =>
            sortedAppointments(session.appointments).map(
                (appointment) => `${column.key}:${appointment.id}`,
            ),
        );
}

const HOUR_LINES =
    'h-(--slot-hour-height) border-t border-table-border first:border-t-0';

/**
 * Bingkai kalender (design/04 §14.3–§14.8): satu-satunya kontainer gulir mendatar, sumbu jam menempel di kiri. Kolom =
 * dokter (Day) atau hari (Week). Satu kartu dalam urutan Tab (roving tabindex, design/07 §5): panah atas/bawah dalam
 * kolom, kiri/kanan ke kolom tetangga (kartu dengan indeks sama, dibatasi panjang kolom), Home/End ke ujung kolom.
 */
export function CalendarGrid({
    calendar,
    view,
    openAppointmentId,
    newAppointmentIds,
    onOpenAppointment,
    onOpenWalkIn,
    pendingFocusId,
    onPendingFocus,
}: CalendarGridProps) {
    const { axis, columns } = calendar;
    const now = useNowTime(calendar.timezone);
    const cardRefs = useRef(new Map<string, HTMLButtonElement>());
    const keysByColumn = columns.map(cardKeys);
    const allKeys = keysByColumn.flat();
    const [focusedKey, setFocusedKey] = useState<string | null>(null);
    const activeKey =
        focusedKey !== null && allKeys.includes(focusedKey)
            ? focusedKey
            : (allKeys[0] ?? null);
    const showNow =
        columns.some((column) => column.date === calendar.today) &&
        now.minute >= axis.start_hour * 60 &&
        now.minute <= axis.end_hour * 60;
    const columnWidth = view === 'week' ? 'min-w-40' : 'min-w-64';
    // Kartu/header ringkas dipakai di Minggu dan di lajur sempit (sesi beririsan); skala jam memakai kasus terburuk itu.
    const anyCompact =
        view === 'week' ||
        columns.some((column) =>
            assignLanes(column.sessions).some(({ lanes }) => lanes > 1),
        );

    useEffect(() => {
        if (pendingFocusId === null) {
            return;
        }

        for (const [key, card] of cardRefs.current) {
            if (key.endsWith(`:${pendingFocusId}`)) {
                onPendingFocus(card);

                return;
            }
        }
    }, [pendingFocusId, calendar, onPendingFocus]);

    function registerCard(key: string): Ref<HTMLButtonElement> {
        return (element) => {
            if (element === null) {
                cardRefs.current.delete(key);
            } else {
                cardRefs.current.set(key, element);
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

                // Kolom tanpa kartu dilewati; kartu terdekat = indeks sama, dibatasi panjang kolom tujuan.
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

        if (key === null) {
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
        <Card
            data-test="calendar-frame"
            style={hourHeightStyle(shortestSessionMinutes(columns), anyCompact)}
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
            <div className="flex w-max min-w-full">
                <HourAxis
                    axis={axis}
                    timezone={calendar.timezone}
                    now={showNow ? now : null}
                />
                {columns.map((column) => (
                    <div
                        key={column.key}
                        className={cn(
                            'flex-1 border-l first:border-l-0',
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
                                    <div key={hour} className={HOUR_LINES}>
                                        <div className="relative top-1/2 border-t border-dashed border-rule" />
                                    </div>
                                ),
                            )}
                            <ColumnGaps
                                gaps={columnGaps(column, axis)}
                                axisStartHour={axis.start_hour}
                            />
                            <div className="absolute inset-x-1 inset-y-0">
                                {assignLanes(column.sessions).map(
                                    ({ session, lane, lanes }) => (
                                        <SessionBlock
                                            key={session.id}
                                            session={session}
                                            lane={lane}
                                            lanes={lanes}
                                            axisStartHour={axis.start_hour}
                                            compact={view === 'week'}
                                            columnKey={column.key}
                                            axisTimezone={calendar.timezone}
                                            openAppointmentId={
                                                openAppointmentId
                                            }
                                            newAppointmentIds={
                                                newAppointmentIds
                                            }
                                            activeCardKey={activeKey}
                                            registerCard={registerCard}
                                            onOpenAppointment={
                                                onOpenAppointment
                                            }
                                            onOpenWalkIn={onOpenWalkIn}
                                        />
                                    ),
                                )}
                            </div>
                            {showNow && (
                                <div
                                    data-test="calendar-now-line"
                                    aria-hidden="true"
                                    style={slotStyle(
                                        now.minute,
                                        now.minute,
                                        axis.start_hour,
                                    )}
                                    className="pointer-events-none absolute inset-x-0 top-(--slot-top) z-10 h-0.5 -translate-y-1/2 bg-now-line"
                                />
                            )}
                        </div>
                    </div>
                ))}
            </div>
        </Card>
    );
}
