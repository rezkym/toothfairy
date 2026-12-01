import { Plus } from 'lucide-react';
import type { Ref } from 'react';
import { AppointmentCard } from '@/components/assistant-calendar/appointment-card';
import { slotStyle } from '@/components/assistant-calendar/calendar-geometry';
import {
    CALENDAR_TEXT,
    capacityText,
    sessionLabel,
    sessionPatientsLabel,
    walkInButtonLabel,
    walkInButtonText,
} from '@/components/assistant-calendar/calendar-text';
import {
    formatSessionTime,
    SESSION_STATE_TONE,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { formatPlainTimeRange } from '@/lib/format-date';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type {
    CalendarAppointment,
    CalendarSession,
} from '@/types/assistant-calendar';

const MAX_LANES = 4;

/** Lebar dan posisi kiri per jumlah lajur (sesi beririsan berdampingan); kelas utuh agar terdeteksi Tailwind. */
const LANE_WIDTH = ['w-full', 'w-1/2', 'w-1/3', 'w-1/4'] as const;
const LANE_LEFT = [
    ['left-0'],
    ['left-0', 'left-1/2'],
    ['left-0', 'left-1/3', 'left-2/3'],
    ['left-0', 'left-1/4', 'left-1/2', 'left-3/4'],
] as const;

type SessionBlockProps = {
    session: CalendarSession;
    lane: number;
    lanes: number;
    axisStartHour: number;
    /** Kolom sempit (Week): kartu pasien memakai varian ringkas; juga bila sesi berbagi lajur (beririsan). */
    compact: boolean;
    openAppointmentId: number | null;
    newAppointmentIds: ReadonlySet<number>;
    /** Kartu yang boleh di urutan Tab (roving): kunci `kolom:id` atau null. */
    activeCardKey: string | null;
    columnKey: string;
    /** Zona sumbu kalender: jam di header tanpa singkatan zona bila zona cabang sama (D-311 (1)). */
    axisTimezone: string;
    registerCard: (key: string) => Ref<HTMLButtonElement>;
    onOpenAppointment: (id: number, trigger: HTMLElement) => void;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
};

export function sortedAppointments(
    appointments: CalendarAppointment[],
): CalendarAppointment[] {
    return [...appointments].sort(
        (a, b) => a.queue_number - b.queue_number || a.id - b.id,
    );
}

/**
 * Blok sesi (design/04 §14.4, D-312 U4 (c)): latar `--primary-soft`, header selalu terlihat (jam berwarna
 * `--primary-active`, cabang, kuota, badge), isi bergulir di dalam blok sehingga tinggi blok tetap jujur terhadap sumbu.
 */
export function SessionBlock({
    session,
    lane,
    lanes,
    axisStartHour,
    compact,
    openAppointmentId,
    newAppointmentIds,
    activeCardKey,
    columnKey,
    axisTimezone,
    registerCard,
    onOpenAppointment,
    onOpenWalkIn,
}: SessionBlockProps) {
    const range = formatSessionTime(session);
    // Zona cabang sama dengan zona sumbu: jam tanpa singkatan (sumbu sudah menyebut zona); beda: pakai singkatan (D-311 (1)).
    const headerRange =
        session.branch_timezone === axisTimezone
            ? formatPlainTimeRange(
                  sessionLocalTime(session.starts_at, session.branch_timezone),
                  sessionLocalTime(session.ends_at, session.branch_timezone),
              )
            : range;
    const capacity = capacityText(session.filled_capacity, session.capacity);
    const laneCount = Math.min(lanes, MAX_LANES);
    const laneIndex = Math.min(lane, laneCount - 1);
    const isFull = session.remaining_capacity === 0;

    return (
        <div
            role="group"
            data-test={`calendar-session-${session.id}`}
            aria-label={sessionLabel(
                range,
                session.doctor_name,
                session.branch_name,
                session.filled_capacity,
                session.capacity,
            )}
            style={slotStyle(
                session.start_minute,
                session.end_minute,
                axisStartHour,
            )}
            className={cn(
                'absolute top-(--slot-top) flex h-(--slot-height) flex-col overflow-hidden rounded-lg border border-border bg-primary-soft',
                LANE_WIDTH[laneCount - 1],
                LANE_LEFT[laneCount - 1][laneIndex],
            )}
        >
            <div
                data-test={`calendar-session-header-${session.id}`}
                title={`${range}, ${session.branch_name}, ${capacity}`}
                className={cn(
                    // Tinggi header TETAP per tampilan (`HEADER_UNITS` di `calendar-geometry.ts`, dijaga test): Hari 60px, ringkas 88px.
                    'flex shrink-0 flex-col gap-0.5 overflow-hidden px-2 py-1.5',
                    compact ? 'h-22' : 'h-15',
                )}
            >
                <div
                    data-test="session-header-main"
                    className="flex h-5 items-center gap-2"
                >
                    <span className="min-w-0 truncate text-sm font-semibold text-primary-active tabular-nums">
                        {headerRange}
                    </span>
                    {!compact && (
                        <span className="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                            {session.branch_name}
                        </span>
                    )}
                    <span className="ml-auto shrink-0 text-xs text-foreground tabular-nums">
                        {capacity}
                    </span>
                </div>
                <div
                    data-test="session-badges"
                    className={cn(
                        'flex gap-1',
                        compact ? 'flex-wrap' : 'flex-nowrap overflow-hidden',
                    )}
                >
                    {/* Urutan: badge terpanjang dulu, supaya tiga badge muat dua baris di kolom ringkas (160px). */}
                    {session.is_running && (
                        <Badge tone="brand">{CALENDAR_TEXT.running}</Badge>
                    )}
                    <Badge tone={SESSION_STATE_TONE[session.state]}>
                        {session.state_label}
                    </Badge>
                    {isFull && (
                        <Badge tone="neutral">{CALENDAR_TEXT.full}</Badge>
                    )}
                    {session.continues_before && (
                        <span className="min-w-0 truncate text-xs text-muted-foreground">
                            {CALENDAR_TEXT.continuesBefore}
                        </span>
                    )}
                    {session.continues_after && (
                        <span className="min-w-0 truncate text-xs text-muted-foreground">
                            {CALENDAR_TEXT.continuesAfter}
                        </span>
                    )}
                </div>
            </div>
            <div
                tabIndex={0}
                aria-label={sessionPatientsLabel(range)}
                className="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto p-1 outline-none focus-visible:outline-2 focus-visible:outline-ring focus-visible:outline-solid"
            >
                {sortedAppointments(session.appointments).map((appointment) => {
                    const key = `${columnKey}:${appointment.id}`;

                    return (
                        <AppointmentCard
                            key={key}
                            ref={registerCard(key)}
                            appointment={appointment}
                            compact={compact || lanes > 1}
                            isOpen={openAppointmentId === appointment.id}
                            isNew={newAppointmentIds.has(appointment.id)}
                            tabIndex={activeCardKey === key ? 0 : -1}
                            onOpen={(trigger) =>
                                onOpenAppointment(appointment.id, trigger)
                            }
                        />
                    );
                })}
                <FreeSpace
                    session={session}
                    range={range}
                    onOpenWalkIn={onOpenWalkIn}
                />
            </div>
        </div>
    );
}

/** Ruang kosong di bawah kartu terakhir (design/04 §14.4, D-309): tombol walk-in, atau alasan dari server. */
function FreeSpace({
    session,
    range,
    onOpenWalkIn,
}: {
    session: CalendarSession;
    range: string;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
}) {
    if (session.walk_in.available) {
        return (
            <button
                type="button"
                data-test="calendar-free-space"
                aria-label={walkInButtonLabel(
                    range,
                    session.remaining_capacity,
                )}
                onClick={(event) => onOpenWalkIn(session, event.currentTarget)}
                className="flex min-h-11 w-full flex-1 items-center justify-center gap-1 rounded-lg border border-dashed border-input text-sm text-muted-foreground outline-none hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
            >
                <Plus aria-hidden="true" className="size-4" />
                {walkInButtonText(session.remaining_capacity)}
            </button>
        );
    }

    if (session.walk_in.reason === null) {
        return null;
    }

    return (
        <p
            data-test="calendar-free-space"
            aria-disabled="true"
            className="px-1 py-2 text-xs text-muted-foreground"
        >
            {session.walk_in.reason}
        </p>
    );
}
