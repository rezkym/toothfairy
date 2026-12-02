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
    ChipPlace,
    SessionChip,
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
import { Button } from '@/components/ui/button';
import {
    formatSessionTime,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { formatPlainTimeRange } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import type { CalendarSession } from '@/types/assistant-calendar';

const MAX_LANES = 4;
/** Ruang minimal untuk teks alasan walk-in: jarak `gap-1` 4px + satu baris `h-4` 16px (V5c N10, D-371). */
const REASON_ROOM_PX = 20;

/** Lebar dan posisi kiri per jumlah lajur (sesi beririsan berdampingan); kelas utuh agar terdeteksi Tailwind. */
const LANE_WIDTH = ['w-full', 'w-1/2', 'w-1/3', 'w-1/4'] as const;
const LANE_LEFT = [
    ['left-0'],
    ['left-0', 'left-1/2'],
    ['left-0', 'left-1/3', 'left-2/3'],
    ['left-0', 'left-1/4', 'left-1/2', 'left-3/4'],
] as const;

/** Garis sisip drag (design/04 §14.11): sebelum atau sesudah kotak tertentu di pita asal. */
export type InsertMark = { id: number; edge: 'before' | 'after' };

type SessionBlockProps = {
    session: CalendarSession;
    lane: number;
    lanes: number;
    axisStartHour: number;
    /** Sesi kosong yang digambar hanya sebagai tujuan drag (D-328, D-368): slot putus-putus tanpa "Daftarkan" atau alasan. */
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
 * Sesi tanpa wadah (design/04 §14.4, D-360, D-362): label kecil "09.30–10.00 · 5/5" di atas kotak pertama, kotak satu per
 * pendaftaran menurut aturan muat deterministik (tanpa gulir, D-371), tombol teks "+N lainnya" ke panel daftar sesi, dan slot
 * "Daftarkan" yang tampak saat hover/fokus (D-367).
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
    // OQ-73: tombol teks disorot "Baru" bila kotak hasil (walk-in/pindah/urut ulang) tersembunyi di "+N".
    const chipIsNew = boxes
        .slice(fit.visibleCount)
        .some((box) => newAppointmentIds.has(box.id));
    const chipButton = (place: ChipPlace) =>
        fit.chip !== null && fit.chipPlace === place ? (
            <SessionTextButton
                sessionId={session.id}
                chipRef={registerChip(sessionKey)}
                isNew={chipIsNew}
                chip={fit.chip}
                place={place}
                single={fit.singleControl}
                phone={phone}
                compact={variant !== 'full'}
                range={range}
                onOpen={(trigger) =>
                    onOpenSessionList(session, columnKey, trigger)
                }
            />
        ) : null;
    const headChip = chipButton('head');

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
                // Sesi tanpa wadah (D-360, D-362): tidak ada latar, garis, atau radius; satu-satunya permukaan = kotak pasien.
                'group absolute top-(--slot-top) flex h-(--slot-height) flex-col gap-1 px-0.5',
                fit.singleControl ? 'py-0' : 'overflow-hidden py-1',
                dragSurface(isDropTarget, emptyTarget),
                LANE_WIDTH[laneCount - 1],
                LANE_LEFT[laneCount - 1][laneIndex],
            )}
        >
            {fit.showLabel && (
                <div className="flex h-4 shrink-0 items-center justify-between gap-1">
                    <p
                        data-test={`calendar-session-label-${session.id}`}
                        className="min-w-0 truncate text-xs leading-4 font-medium text-muted-foreground tabular-nums"
                    >
                        {sessionShortLabel(
                            shortRange,
                            session.filled_capacity,
                            session.capacity,
                        )}
                    </p>
                    {headChip}
                </div>
            )}
            {fit.visibleCount > 0 && (
                <div
                    data-test="calendar-box-list"
                    className={cn(
                        'flex shrink-0 flex-col gap-1',
                        fit.singleControl && 'h-full',
                    )}
                >
                    {boxes.slice(0, fit.visibleCount).map((box, index) => {
                        const key = `${columnKey}:${box.id}`;
                        const tabIndex = activeCardKey === key ? 0 : -1;
                        const last = index === fit.visibleCount - 1;

                        return (
                            <div
                                key={key}
                                className={cn(
                                    'relative flex shrink-0 items-center gap-1',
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
                                                ? '-top-1'
                                                : '-bottom-1',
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
                                {last && chipButton('inline')}
                            </div>
                        );
                    })}
                </div>
            )}
            {chipButton('below')}
            {chipButton('alone')}
            {fit.showRegister && (
                <RegisterSlot
                    session={session}
                    range={range}
                    phone={phone}
                    onOpenWalkIn={onOpenWalkIn}
                />
            )}
            {/* Alasan walk-in hanya bila sisa ruang ≥ jarak + satu baris teks (V5c N10); selain itu di title/aria-label sesi. */}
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
 * Tanda drag pada rentang sesi (D-368): sesi biasa tanpa permukaan; sesi kosong yang muncul saat drag = garis putus-putus 1px
 * `--input` tanpa latar (D-328/D-329); tujuan sah di bawah pointer = latar `--primary-soft` + cincin `--primary`.
 */
function dragSurface(isDropTarget: boolean, emptyTarget: boolean): string {
    // Sesi kosong tanpa kotak: garis tetap saat menyala (D-329); label menjauh 6px dari garis agar tidak menempel.
    const empty =
        emptyTarget && 'rounded-sm border border-dashed border-input px-1.5';

    return cn(
        empty,
        isDropTarget && 'rounded-sm bg-primary-soft ring-2 ring-primary',
    );
}

/**
 * Tinggi/letak tombol teks per tempat (D-366, D-371). Ponsel: target nyata 44px (sebaris = setinggi kotak `min-h-11`, di bawah
 * = `h-11`), tidak diperluas lewat `after:` agar tidak menimpa kotak di dekatnya; aturan muat tidak menaruhnya di kepala.
 */
function textButtonPlace(
    place: ChipPlace,
    single: boolean,
    phone: boolean,
): string {
    if (single) {
        return SINGLE_CONTROL;
    }

    switch (place) {
        case 'head':
            return 'h-4';
        case 'inline':
            return 'h-auto self-stretch';
        case 'below':
            return phone ? 'h-11 self-start' : 'h-4 self-start';
        case 'alone':
            return 'h-full self-start';
    }
}

/**
 * Tombol teks sesi "+N lainnya" / "N pasien" / "Daftarkan" (design/04 §14.4, design/07 §2d, D-366): `Button` ghost tanpa
 * border, latar, atau pil; membuka panel daftar pasien sesi. "Daftarkan" di kepala/sebaris tampak saat hover/fokus di desktop.
 */
function SessionTextButton({
    sessionId,
    chipRef,
    isNew,
    chip,
    place,
    single,
    phone,
    compact,
    range,
    onOpen,
}: {
    sessionId: number;
    chipRef: (element: HTMLButtonElement | null) => void;
    isNew: boolean;
    chip: SessionChip;
    place: ChipPlace;
    single: boolean;
    phone: boolean;
    compact: boolean;
    range: string;
    onOpen: (trigger: HTMLElement) => void;
}) {
    const reveal = chip.kind === 'register' && !phone && !isNew;

    return (
        <Button
            ref={chipRef}
            type="button"
            variant="ghost"
            size="sm"
            data-test={`calendar-session-chip-${sessionId}`}
            // Teks tampak "Baru" ikut di nama aksesibel (R2c S2, WCAG 2.5.3).
            aria-label={
                isNew
                    ? `${chipLabel(chip, range)}, ${CALENDAR_TEXT.newBadge}`
                    : chipLabel(chip, range)
            }
            onClick={(event) => onOpen(event.currentTarget)}
            className={cn(
                'shrink-0 rounded-sm px-1 text-xs font-medium tabular-nums',
                isNew
                    ? 'bg-brand-pink-soft text-foreground'
                    : 'text-muted-foreground',
                reveal &&
                    'opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 focus-visible:opacity-100',
                textButtonPlace(place, single, phone),
            )}
        >
            {chipText(chip, compact)}
            {isNew && ` · ${CALENDAR_TEXT.newBadge}`}
        </Button>
    );
}

/**
 * Slot "Daftarkan" (design/04 §14.4 "Ruang kosong", D-367): baris tipis 24px di sisa ruang sesi di bawah kotak. Desktop tampak hanya saat
 * hover/fokus di rentang sesi (garis putus-putus 1px `--input`); ponsel selalu tampak sebagai "+ Daftarkan" tanpa garis,
 * minimal 44px. Selalu fokusabel dengan nama lengkap.
 */
function RegisterSlot({
    session,
    range,
    phone,
    onOpenWalkIn,
}: {
    session: CalendarSession;
    range: string;
    phone: boolean;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
}) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            data-test="calendar-free-space"
            aria-label={walkInButtonLabel(range, session.remaining_capacity)}
            onClick={(event) => onOpenWalkIn(session, event.currentTarget)}
            className={cn(
                'w-full shrink-0 justify-start gap-1 rounded-sm px-2 text-xs text-muted-foreground',
                // Desktop: slot tipis 24px; hover tetap putih dengan garis lebih gelap (bukan blok abu besar).
                phone
                    ? 'h-11'
                    : 'h-6 border border-dashed border-input opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 hover:border-muted-foreground hover:bg-card focus-visible:opacity-100',
            )}
        >
            <Plus aria-hidden="true" />
            {CALENDAR_TEXT.registerShort}
        </Button>
    );
}
