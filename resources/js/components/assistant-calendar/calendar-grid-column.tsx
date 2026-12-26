import { rootFontScale } from '@/components/assistant-calendar/spacing-px';
import { ColumnGaps } from '@/components/assistant-calendar/column-gaps';
import { ColumnHeader } from '@/components/assistant-calendar/column-header';
import { isEmptySession } from '@/components/assistant-calendar/calendar-drag';
import type { DragState } from '@/components/assistant-calendar/calendar-drag';
import {
    assignLanes,
    axisStyle,
    columnGaps,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    boxVariant,
    sessionFitLayout,
    visibleBoxIds,
} from '@/components/assistant-calendar/calendar-grid-fit';
import type { FitContext } from '@/components/assistant-calendar/calendar-grid-fit';
import {
    insertMarkFor,
    isDropTarget,
    showsEmptySession,
} from '@/components/assistant-calendar/calendar-grid-targets';
import type { HeldTarget } from '@/components/assistant-calendar/calendar-grid-targets';
import { SessionBlock } from '@/components/assistant-calendar/session-block';
import type { SessionBlockProps } from '@/components/assistant-calendar/session-block';
import { cn } from '@/lib/utils';
import type {
    CalendarAxis,
    CalendarColumn,
    CalendarView,
} from '@/types/assistant-calendar';

/** Prop `SessionBlock` yang sama untuk semua sesi semua kolom (diteruskan apa adanya dari grid). */
export type GridBlockProps = Pick<
    SessionBlockProps,
    | 'phone'
    | 'axisTimezone'
    | 'openAppointmentId'
    | 'newAppointmentIds'
    | 'activeCardKey'
    | 'dragSourceId'
    | 'registerCard'
    | 'registerSession'
    | 'registerChip'
    | 'onOpenAppointment'
    | 'onOpenWalkIn'
    | 'onOpenSessionList'
    | 'onReject'
    | 'onApprove'
>;

type CalendarGridColumnProps = {
    column: CalendarColumn;
    view: CalendarView;
    today: string;
    axis: CalendarAxis;
    /** Menit garis waktu sekarang; null = garis tidak digambar di kolom ini. */
    nowMinute: number | null;
    widthClass: string;
    /** Hanya kolom pertama yang diukur (semua kolom selebar sama): lebar lajur untuk aturan muat (D-375). */
    onWidth: ((width: number) => void) | null;
    fitContext: FitContext;
    dragState: DragState | null;
    held: HeldTarget | null;
    movingAppointmentId: number | null;
    blockProps: GridBlockProps;
};

/** Garis jam halus 1px `--border`; garis setengah jam dibuang (D-361). */
const HOUR_LINES =
    'h-(--calendar-hour-height) border-t border-border first:border-t-0';

/**
 * Satu kolom kalender (domains/08-assistant-calendar/ui.md §2.4, §2.6, §2.7; domains/08-assistant-calendar/ui-calendar-grid.md §3.1, §3.4): kepala kolom, garis jam, celah Tidak tersedia/Cuti, garis sekarang, dan sesi
 * berlajur. Lajur hanya dari pita yang dirender (D-329).
 */
export function CalendarGridColumn({
    column,
    view,
    today,
    axis,
    nowMinute,
    widthClass,
    onWidth,
    fitContext,
    dragState,
    held,
    movingAppointmentId,
    blockProps,
}: CalendarGridColumnProps) {
    return (
        <div
            className={cn(
                'flex-1 border-l border-border first:border-l-0',
                widthClass,
            )}
        >
            <ColumnHeader column={column} view={view} today={today} />
            <div
                data-test={`calendar-column-${column.key}`}
                style={axisStyle(axis)}
                className="relative h-(--slot-height)"
            >
                {Array.from(
                    { length: axis.end_hour - axis.start_hour },
                    (_, hour) => (
                        <div key={hour} className={HOUR_LINES} />
                    ),
                )}
                <ColumnGaps
                    gaps={columnGaps(column, axis)}
                    axisStartHour={axis.start_hour}
                />
                {nowMinute !== null && (
                    <div
                        data-test="calendar-now-line"
                        aria-hidden="true"
                        style={slotStyle(nowMinute, nowMinute, axis.start_hour)}
                        // Garis sekarang 1px (D-369) digambar SEBELUM sesi: kotak opak menutupnya tanpa z-index,
                        // jadi teks status tidak tampak tercoret; garis tetap melintas di sela kotak dan ruang kosong.
                        className="pointer-events-none absolute inset-x-0 top-(--slot-top) h-px -translate-y-1/2 bg-now-line"
                    />
                )}
                {/* Sesi 2px dari pembatas kolom + lajur `px-0.5` = kotak 4px dari pembatas dan antar-lajur (D-361). */}
                <div
                    // Kolom pertama diukur (semua kolom selebar sama): lebar lajur untuk aturan muat (D-375).
                    ref={
                        onWidth === null
                            ? undefined
                            : (element) => observeWidth(element, onWidth)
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
                                    dragState,
                                    { columnKey: column.key, session },
                                    held,
                                    movingAppointmentId,
                                ),
                        ),
                    ).map(({ session, lane, lanes }) => (
                        <SessionBlock
                            key={session.id}
                            {...blockProps}
                            session={session}
                            lane={lane}
                            lanes={lanes}
                            axisStartHour={axis.start_hour}
                            emptyTarget={isEmptySession(session)}
                            variant={boxVariant(view, lanes)}
                            layout={sessionFitLayout(
                                fitContext,
                                column,
                                session,
                            )}
                            columnKey={column.key}
                            isDropTarget={isDropTarget(dragState, {
                                columnKey: column.key,
                                session,
                            })}
                            insertMark={
                                dragState?.source.columnKey === column.key
                                    ? insertMarkFor(
                                          dragState,
                                          visibleBoxIds(
                                              session,
                                              fitContext,
                                              column,
                                          ),
                                      )
                                    : null
                            }
                        />
                    ))}
                </div>
            </div>
        </div>
    );
}

/**
 * Mengukur lebar elemen seketika saat terpasang lalu mengamatinya (ResizeObserver, dibulatkan ke px) dan mengembalikan
 * pembersih ref React 19. Tanpa ResizeObserver (jsdom) lebar tetap `null`: hanya aturan tinggi yang berlaku.
 * Lebar yang diteruskan sudah dibagi skala huruf dasar halaman (domains/08-assistant-calendar/ui-calendar-grid.md §3.1).
 */
function observeWidth(
    element: HTMLDivElement | null,
    onWidth: (width: number) => void,
): (() => void) | undefined {
    if (element === null || typeof ResizeObserver === 'undefined') {
        return undefined;
    }

    function scaledWidth(px: number): number {
        const fontSize = getComputedStyle(document.documentElement).fontSize;
        return Math.round(px / rootFontScale(fontSize));
    }

    // Ukur seketika saat terpasang (ref dipanggil di fase commit; pembaruan state di sana diproses sebelum paint), agar bingkai
    // pertama sudah memakai aturan lebar (K4 putaran 5; callback ResizeObserver bisa datang sesudah bingkai pertama).
    const initial = scaledWidth(element.getBoundingClientRect().width);

    if (initial > 0) {
        onWidth(initial);
    }

    const observer = new ResizeObserver((entries) => {
        const width = scaledWidth(entries[0]?.contentRect.width ?? 0);

        if (width > 0) {
            onWidth(width);
        }
    });

    observer.observe(element);

    return () => observer.disconnect();
}
