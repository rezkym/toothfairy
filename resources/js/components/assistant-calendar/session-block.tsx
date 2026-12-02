import { useDroppable } from '@dnd-kit/core';
import { Plus } from 'lucide-react';
import type { Ref } from 'react';
import { SINGLE_CONTROL } from '@/components/assistant-calendar/appointment-card';
import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import { DraggableCard } from '@/components/assistant-calendar/draggable-card';
import { sessionBoxes } from '@/components/assistant-calendar/calendar-drag';
import {
    fitSessionBoxes,
    sessionHeightPx,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import type {
    SessionChip,
    SessionFit,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    CALENDAR_TEXT,
    chipLabel,
    chipText,
    sessionLabel,
    sessionShortLabel,
    walkInButtonLabel,
} from '@/components/assistant-calendar/calendar-text';
import { PendingAppointmentCard } from '@/components/assistant-calendar/pending-appointment-card';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import {
    formatSessionTime,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { formatPlainTimeRange } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import type { CalendarSession } from '@/types/assistant-calendar';

const MAX_LANES = 4;
/** Ruang minimal untuk teks alasan walk-in: jarak `gap-2` 8px + satu baris `h-4` 16px (V5c N10). */
const REASON_ROOM_PX = 24;

/** Lebar dan posisi kiri per jumlah lajur (sesi beririsan berdampingan); kelas utuh agar terdeteksi Tailwind. */
const LANE_WIDTH = ['w-full', 'w-1/2', 'w-1/3', 'w-1/4'] as const;
const LANE_LEFT = [
    ['left-0'],
    ['left-0', 'left-1/2'],
    ['left-0', 'left-1/3', 'left-2/3'],
    ['left-0', 'left-1/4', 'left-1/2', 'left-3/4'],
] as const;

const FOCUS_RING =
    'outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid';
/** Area "Daftarkan" ponsel: tampak 24px, area sentuh diperluas 10px atas-bawah menjadi 44px (keputusan orchestrator B3/C1). */
const PHONE_REGISTER_TOUCH =
    'relative after:absolute after:inset-x-0 after:-inset-y-2.5';

/** Garis sisip drag (design/04 §14.11): sebelum atau sesudah kotak tertentu di pita asal. */
export type InsertMark = { id: number; edge: 'before' | 'after' };

type SessionBlockProps = {
    session: CalendarSession;
    lane: number;
    lanes: number;
    axisStartHour: number;
    /** Sesi kosong yang digambar hanya sebagai tujuan drag (D-328): pita samar tanpa "Daftarkan", chip, atau alasan. */
    emptyTarget: boolean;
    variant: BoxVariant;
    phone: boolean;
    columnKey: string;
    /** Zona sumbu: jam label tanpa singkatan zona bila zona cabang sama (D-311 (1)). */
    axisTimezone: string;
    openAppointmentId: number | null;
    newAppointmentIds: ReadonlySet<number>;
    /** Kotak yang boleh di urutan Tab (roving): kunci `kolom:id` atau null. */
    activeCardKey: string | null;
    /** Kotak yang sedang diambil atau menunggu dialog pindah (bayangan). */
    dragSourceId: number | null;
    /** Pita tujuan sah dari sesi lain sedang di bawah drag (cincin + `--primary-soft`). */
    isDropTarget: boolean;
    insertMark: InsertMark | null;
    registerCard: (key: string) => Ref<HTMLButtonElement>;
    registerSession: (key: string) => Ref<HTMLDivElement>;
    /** Chip pita (kunci `kolom:sesi`): tujuan fokus bila kotak hasil tersembunyi di "+N" (OQ-73). */
    registerChip: (key: string) => (element: HTMLButtonElement | null) => void;
    onOpenAppointment: (id: number, trigger: HTMLElement) => void;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
    onOpenSessionList: (
        session: CalendarSession,
        columnKey: string,
        trigger: HTMLElement,
    ) => void;
    onReject: (target: RejectTarget, trigger: HTMLElement) => void;
    onChanged: () => void;
};

/**
 * Pita sesi (design/04 §14.4 v2, D-313, D-318): latar `--muted` netral tanpa header/badge, label kecil "09.30–10.00 · 5/5",
 * kotak satu per pendaftaran menurut aturan muat deterministik (tanpa gulir), chip "+N pasien" ke panel daftar sesi, dan
 * area "Daftarkan" yang tampak saat hover/fokus.
 */
export function SessionBlock({
    session,
    lane,
    lanes,
    axisStartHour,
    emptyTarget,
    variant,
    phone,
    columnKey,
    axisTimezone,
    openAppointmentId,
    newAppointmentIds,
    activeCardKey,
    dragSourceId,
    isDropTarget,
    insertMark,
    registerCard,
    registerSession,
    registerChip,
    onOpenAppointment,
    onOpenWalkIn,
    onOpenSessionList,
    onReject,
    onChanged,
}: SessionBlockProps) {
    const sessionKey = `${columnKey}:${session.id}`;
    const { setNodeRef } = useDroppable({
        id: `session:${sessionKey}`,
        data: { columnKey, session },
    });
    const range = formatSessionTime(session);
    // Zona cabang sama dengan zona sumbu: jam tanpa singkatan (sumbu sudah menyebut zona); beda: pakai singkatan (D-311 (1)).
    const shortRange =
        session.branch_timezone === axisTimezone
            ? formatPlainTimeRange(
                  sessionLocalTime(session.starts_at, session.branch_timezone),
                  sessionLocalTime(session.ends_at, session.branch_timezone),
              )
            : range;
    const laneCount = Math.min(lanes, MAX_LANES);
    const laneIndex = Math.min(lane, laneCount - 1);
    const boxes = sessionBoxes(session);
    // Pita tujuan sesi kosong bukan jalur walk-in (D-328): walk-in ke sesi kosong lewat halaman Walk-in.
    const walkIn = session.walk_in.available && !emptyTarget;
    const fit = fitSessionBoxes(
        sessionHeightPx(session.end_minute - session.start_minute),
        boxes.length,
        walkIn,
        phone,
    );
    const label = sessionLabel({
        range,
        doctorName: session.doctor_name,
        branchName: session.branch_name,
        stateLabel: session.state_label,
        filled: session.filled_capacity,
        capacity: session.capacity,
        isRunning: session.is_running,
        isFull: session.remaining_capacity === 0,
        continuesBefore: session.continues_before,
        continuesAfter: session.continues_after,
        walkInReason: session.walk_in.available ? null : session.walk_in.reason,
    });
    const registerBand = registerSession(sessionKey);
    // OQ-73: chip disorot "Baru" bila kotak hasil (walk-in/pindah/urut ulang) tersembunyi di "+N".
    const chipIsNew = boxes
        .slice(fit.visibleCount)
        .some((box) => newAppointmentIds.has(box.id));

    return (
        <div
            ref={(element) => {
                setNodeRef(element);

                if (typeof registerBand === 'function') {
                    registerBand(element);
                }
            }}
            role="group"
            data-test={`calendar-session-${session.id}`}
            aria-label={label}
            title={label}
            style={slotStyle(
                session.start_minute,
                session.end_minute,
                axisStartHour,
            )}
            className={cn(
                'group absolute top-(--slot-top) flex h-(--slot-height) flex-col gap-2 rounded-lg',
                fit.singleControl ? 'px-1 py-0' : 'overflow-hidden p-1',
                bandSurface(isDropTarget, emptyTarget),
                LANE_WIDTH[laneCount - 1],
                LANE_LEFT[laneCount - 1][laneIndex],
            )}
        >
            {fit.showLabel && (
                <p
                    data-test={`calendar-session-label-${session.id}`}
                    // Di atas garis waktu sekarang (V5 C2): lapisan z-20 + latar pita agar teks tidak tertembus garis.
                    className={cn(
                        'relative z-20 h-4 shrink-0 truncate text-xs leading-4 font-medium text-muted-foreground tabular-nums',
                        emptyTarget && !isDropTarget ? 'bg-card' : 'bg-muted',
                    )}
                >
                    {sessionShortLabel(
                        shortRange,
                        session.filled_capacity,
                        session.capacity,
                    )}
                </p>
            )}
            {fit.visibleCount > 0 && (
                <div
                    data-test="calendar-box-list"
                    className={cn(
                        // Di atas garis waktu sekarang (V5b N2): teks kotak sesi berjalan tidak tercoret.
                        'relative z-20 flex shrink-0 flex-col gap-2',
                        fit.singleControl && 'h-full',
                    )}
                >
                    {boxes.slice(0, fit.visibleCount).map((box, index) => {
                        const key = `${columnKey}:${box.id}`;
                        const tabIndex = activeCardKey === key ? 0 : -1;
                        const withChip =
                            fit.chipInline &&
                            fit.chip !== null &&
                            index === fit.visibleCount - 1;

                        return (
                            <div
                                key={key}
                                className={cn(
                                    'relative flex shrink-0 items-center gap-2',
                                    fit.singleControl && 'h-full',
                                )}
                            >
                                {insertMark?.id === box.id && (
                                    <span
                                        data-test="calendar-insert-line"
                                        aria-hidden="true"
                                        className={cn(
                                            'pointer-events-none absolute inset-x-0 h-0.5 rounded-full bg-primary',
                                            insertMark.edge === 'before'
                                                ? '-top-1.5'
                                                : '-bottom-1.5',
                                        )}
                                    />
                                )}
                                {box.is_pending ? (
                                    <div className="min-w-0 flex-1">
                                        <PendingAppointmentCard
                                            ref={registerCard(key)}
                                            pending={box}
                                            range={range}
                                            isOpen={
                                                openAppointmentId === box.id
                                            }
                                            tabIndex={tabIndex}
                                            variant={variant}
                                            phone={phone}
                                            onOpen={(trigger) =>
                                                onOpenAppointment(
                                                    box.id,
                                                    trigger,
                                                )
                                            }
                                            onReject={onReject}
                                            onChanged={onChanged}
                                        />
                                    </div>
                                ) : (
                                    <DraggableCard
                                        ref={registerCard(key)}
                                        dragId={`box:${key}`}
                                        dragData={{ columnKey, session }}
                                        appointment={box}
                                        isOpen={openAppointmentId === box.id}
                                        isNew={newAppointmentIds.has(box.id)}
                                        isDragSource={dragSourceId === box.id}
                                        tabIndex={tabIndex}
                                        variant={variant}
                                        phone={phone}
                                        fillHeight={fit.singleControl}
                                        onOpen={(trigger) =>
                                            onOpenAppointment(box.id, trigger)
                                        }
                                    />
                                )}
                                {withChip && fit.chip !== null && (
                                    <SessionChipButton
                                        sessionId={session.id}
                                        chipRef={registerChip(sessionKey)}
                                        isNew={chipIsNew}
                                        chip={fit.chip}
                                        fit={fit}
                                        phone={phone}
                                        range={range}
                                        onOpen={(trigger) =>
                                            onOpenSessionList(
                                                session,
                                                columnKey,
                                                trigger,
                                            )
                                        }
                                    />
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
            {!fit.chipInline && fit.chip !== null && (
                <SessionChipButton
                    sessionId={session.id}
                    chipRef={registerChip(sessionKey)}
                    isNew={chipIsNew}
                    chip={fit.chip}
                    fit={fit}
                    phone={phone}
                    range={range}
                    onOpen={(trigger) =>
                        onOpenSessionList(session, columnKey, trigger)
                    }
                />
            )}
            {fit.showRegister && (
                <RegisterButton
                    session={session}
                    range={range}
                    phone={phone}
                    single={fit.singleControl}
                    onOpenWalkIn={onOpenWalkIn}
                />
            )}
            {/* Alasan walk-in hanya bila sisa ruang ≥ jarak + satu baris teks (V5c N10); selain itu di title/aria-label pita. */}
            {!emptyTarget &&
                !session.walk_in.available &&
                session.walk_in.reason !== null &&
                fit.spareHeight >= REASON_ROOM_PX && (
                    <p
                        data-test="calendar-free-space"
                        aria-disabled="true"
                        className="h-4 shrink-0 truncate px-1 text-xs leading-4 text-muted-foreground opacity-0 group-focus-within:opacity-100 group-hover:opacity-100"
                    >
                        {session.walk_in.reason}
                    </p>
                )}
        </div>
    );
}

/**
 * Permukaan pita: pita biasa = `--muted` dengan garis kiri 2px `--border` (D-318); sesi kosong yang muncul saat drag = samar
 * (latar `--card`, garis putus-putus `--input` 1px di semua sisi, D-328/D-329). Tujuan sah di bawah drag = cincin +
 * `--primary-soft` menggantikan latar.
 */
function bandSurface(isDropTarget: boolean, emptyTarget: boolean): string {
    const edge = emptyTarget
        ? 'border border-dashed border-input'
        : 'border-l-2 border-border';

    if (isDropTarget) {
        return cn(edge, 'bg-primary-soft ring-2 ring-primary');
    }

    return cn(edge, emptyTarget ? 'bg-card' : 'bg-muted');
}

/**
 * Chip "+N pasien" / "N pasien" / "Daftarkan" (design/04 §14.4): membuka panel daftar pasien sesi. Sebaris di kanan kotak
 * terakhir atau sendiri (pita lebih pendek dari kotak). Di atas garis waktu sekarang (V5 C2).
 */
function SessionChipButton({
    sessionId,
    chipRef,
    isNew,
    chip,
    fit,
    phone,
    range,
    onOpen,
}: {
    sessionId: number;
    chipRef: (element: HTMLButtonElement | null) => void;
    isNew: boolean;
    chip: SessionChip;
    fit: SessionFit;
    phone: boolean;
    range: string;
    onOpen: (trigger: HTMLElement) => void;
}) {
    return (
        <button
            ref={chipRef}
            type="button"
            data-test={`calendar-session-chip-${sessionId}`}
            // Teks tampak "Baru" ikut di nama aksesibel (R2c S2, WCAG 2.5.3).
            aria-label={
                isNew
                    ? `${chipLabel(chip, range)}, ${CALENDAR_TEXT.newBadge}`
                    : chipLabel(chip, range)
            }
            onClick={(event) => onOpen(event.currentTarget)}
            className={cn(
                'z-20 shrink-0 self-start rounded-full border border-border px-3 text-xs font-medium whitespace-nowrap tabular-nums hover:bg-accent',
                isNew
                    ? 'bg-brand-pink-soft text-foreground'
                    : 'bg-card text-muted-foreground',
                FOCUS_RING,
                chipHeight(fit, phone),
            )}
        >
            {chipText(chip)}
            {isNew && ` · ${CALENDAR_TEXT.newBadge}`}
        </button>
    );
}

function chipHeight(fit: SessionFit, phone: boolean): string {
    if (fit.singleControl) {
        return SINGLE_CONTROL;
    }

    return cn(
        'relative',
        fit.chipInline && 'self-center',
        phone ? 'min-h-11' : 'h-6',
    );
}

/**
 * Area "Daftarkan" (design/04 §14.4 "Ruang kosong", D-318 (6)): desktop tampak hanya saat hover pita atau fokus, ponsel ikon
 * `Plus` 24px yang selalu tampak dengan area 44px. Selalu fokusabel dengan nama lengkap.
 */
function RegisterButton({
    session,
    range,
    phone,
    single,
    onOpenWalkIn,
}: {
    session: CalendarSession;
    range: string;
    phone: boolean;
    single: boolean;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
}) {
    return (
        <button
            type="button"
            data-test="calendar-free-space"
            aria-label={walkInButtonLabel(range, session.remaining_capacity)}
            onClick={(event) => onOpenWalkIn(session, event.currentTarget)}
            className={cn(
                'flex w-full shrink-0 items-center rounded-sm text-xs font-medium text-muted-foreground hover:bg-accent',
                FOCUS_RING,
                phone
                    ? 'justify-end px-1'
                    : 'h-6 gap-1 px-2 opacity-0 group-hover:opacity-100 focus-visible:opacity-100',
                phone &&
                    (single ? SINGLE_CONTROL : cn('h-6', PHONE_REGISTER_TOUCH)),
            )}
        >
            <Plus aria-hidden="true" className={phone ? 'size-6' : 'size-4'} />
            {!phone && CALENDAR_TEXT.registerShort}
        </button>
    );
}
