import { useDroppable } from '@dnd-kit/core';
import type { Ref } from 'react';
import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import { slotStyle } from '@/components/assistant-calendar/calendar-geometry';
import type {
    ChipPlace,
    SessionFit,
    SessionWidth,
} from '@/components/assistant-calendar/calendar-geometry';
import { sessionShortLabel } from '@/components/assistant-calendar/calendar-text';
import { RegisterSlot } from '@/components/assistant-calendar/register-slot';
import {
    sessionBlockView,
    sideLabelText,
} from '@/components/assistant-calendar/session-block-view';
import { SessionBoxRow } from '@/components/assistant-calendar/session-box-row';
import { SessionLabelCell } from '@/components/assistant-calendar/session-label-cell';
import { SessionTextButton } from '@/components/assistant-calendar/session-text-button';
import { SessionWalkInReason } from '@/components/assistant-calendar/session-walk-in-reason';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import type { ApproveTarget } from '@/components/assistant-calendar/panels/use-approve-appointment';
import { cn } from '@/lib/utils';
import type { CalendarSession } from '@/types/assistant-calendar';

export const MAX_LANES = 4;

/** Lebar dan posisi kiri per jumlah lajur (sesi beririsan berdampingan); kelas utuh agar terdeteksi Tailwind. */
const LANE_WIDTH = ['w-full', 'w-1/2', 'w-1/3', 'w-1/4'] as const;
const LANE_LEFT = [
    ['left-0'],
    ['left-0', 'left-1/2'],
    ['left-0', 'left-1/3', 'left-2/3'],
    ['left-0', 'left-1/4', 'left-1/2', 'left-3/4'],
] as const;

/** Garis sisip drag (domains/08-assistant-calendar/ui-calendar-grid.md §3.6): sebelum atau sesudah kotak tertentu di pita asal. */
export type InsertMark = { id: number; edge: 'before' | 'after' };

export type SessionBlockProps = {
    session: CalendarSession;
    lane: number;
    lanes: number;
    axisStartHour: number;
    /** Sesi kosong yang digambar hanya sebagai tujuan drag (D-328, D-368): slot putus-putus tanpa "Daftarkan" atau alasan. */
    emptyTarget: boolean;
    variant: BoxVariant;
    /**
     * Masukan aturan muat saat diam, dihitung grid (sama dengan roving tabindex/drag): `narrow` = Week atau lajur beririsan
     * (D-372: sesi yang kepalanya tidak muat menjadi label + "N pasien" tanpa kotak); `width` = lebar lajur terukur + teks
     * label kiri (D-375: nama kotak ≥ 48px, bila tidak kotak dilipat). Dihitung dari keadaan diam agar kotak tidak hilang saat
     * drag dimulai.
     */
    layout: { narrow: boolean; width: SessionWidth | null };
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
    onApprove: (target: ApproveTarget, trigger: HTMLElement) => void;
};

/**
 * Sesi tanpa wadah (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-360, D-362): label kecil "09.30–10.00 · 5/5" di atas kotak pertama, kotak satu per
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
    layout,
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
    onApprove,
}: SessionBlockProps) {
    const sessionKey = `${columnKey}:${session.id}`;
    const { setNodeRef } = useDroppable({
        id: `session:${sessionKey}`,
        data: { columnKey, session },
    });
    const laneCount = Math.min(lanes, MAX_LANES);
    const laneIndex = Math.min(lane, laneCount - 1);
    const {
        range,
        shortRange,
        boxes,
        fit,
        showStatus,
        label,
        chipIsNew,
        detail,
        overlay,
    } = sessionBlockView(session, {
        emptyTarget,
        variant,
        layout,
        phone,
        axisTimezone,
        newAppointmentIds,
    });
    const registerBand = registerSession(sessionKey);
    const chipButton = (place: ChipPlace) =>
        fit.chip !== null && fit.chipPlace === place ? (
            <SessionTextButton
                sessionId={session.id}
                chipRef={registerChip(sessionKey)}
                isNew={chipIsNew}
                chip={fit.chip}
                place={place}
                fit={fit}
                overlay={overlay}
                phone={phone}
                // Ponsel ikut ringkas "+N" agar nama pasien mendapat ruang (R4 no. 12, D-373); langkah lipat (a) D-377.
                compact={variant !== 'full' || phone || fit.compactChip}
                range={range}
                detail={detail}
                onOpen={(trigger) =>
                    onOpenSessionList(session, columnKey, trigger)
                }
            />
        ) : null;
    const labelChip = chipButton('head');
    const sideLabel = fit.sideLabel && (
        <SessionLabelCell
            sessionId={session.id}
            side
            text={sideLabelText(session, axisTimezone)}
            overlay={overlay ? labelChip : null}
            mark={fit.delayMark}
            delayMinutes={session.delay_minutes}
            pastHoursMark={fit.pastHoursMark}
            pastHoursCount={session.past_hours_unserved_count}
        />
    );
    // Label kepala memakai jam mulai + kuota bila salah satu penanda meminta (D-717, D-783).
    const startOnly =
        fit.delayMark?.startOnly === true ||
        fit.pastHoursMark?.startOnly === true;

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
                // Tanpa overflow-hidden: aturan muat menjamin isi tidak melebihi sesi, dan cincin fokus kotak (2px + jarak 2px)
                // tidak terpotong (R4 no. 6).
                'group absolute top-(--slot-top) flex h-(--slot-height) flex-col gap-1 px-0.5',
                bandPadding(fit),
                dragSurface(isDropTarget, emptyTarget),
                LANE_WIDTH[laneCount - 1],
                LANE_LEFT[laneCount - 1][laneIndex],
            )}
        >
            {fit.showLabel && (
                <div className="flex h-4 shrink-0 items-center justify-between gap-1">
                    <SessionLabelCell
                        sessionId={session.id}
                        side={false}
                        text={
                            startOnly
                                ? sideLabelText(session, axisTimezone)
                                : sessionShortLabel(
                                      shortRange,
                                      session.filled_capacity,
                                      session.capacity,
                                  )
                        }
                        overlay={overlay ? labelChip : null}
                        mark={fit.delayMark}
                        delayMinutes={session.delay_minutes}
                        pastHoursMark={fit.pastHoursMark}
                        pastHoursCount={session.past_hours_unserved_count}
                    />
                    {!overlay && labelChip}
                </div>
            )}
            {fit.sideLabel && fit.visibleCount === 0 && (
                <div
                    className={cn(
                        'flex min-h-8 shrink-0 items-center gap-1',
                        fit.singleControl && 'h-full',
                    )}
                >
                    {sideLabel}
                    {chipButton('inline')}
                    {chipButton('alone')}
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

                        return (
                            <SessionBoxRow
                                key={key}
                                box={box}
                                index={index}
                                fit={fit}
                                insertMark={insertMark}
                                sideLabel={index === 0 && sideLabel}
                                inlineChip={
                                    index === fit.visibleCount - 1 &&
                                    chipButton('inline')
                                }
                                session={session}
                                columnKey={columnKey}
                                range={range}
                                showStatus={showStatus}
                                variant={variant}
                                phone={phone}
                                tabIndex={activeCardKey === key ? 0 : -1}
                                isOpen={openAppointmentId === box.id}
                                isNew={newAppointmentIds.has(box.id)}
                                isDragSource={dragSourceId === box.id}
                                cardRef={registerCard(key)}
                                onOpen={(trigger) =>
                                    onOpenAppointment(box.id, trigger)
                                }
                                onReject={onReject}
                                onApprove={onApprove}
                            />
                        );
                    })}
                </div>
            )}
            {chipButton('below')}
            {!fit.sideLabel && chipButton('alone')}
            {fit.showRegister && (
                <RegisterSlot
                    session={session}
                    range={range}
                    phone={phone}
                    onOpenWalkIn={onOpenWalkIn}
                />
            )}
            <SessionWalkInReason
                session={session}
                emptyTarget={emptyTarget}
                spareHeight={fit.spareHeight}
            />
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

/** Padding atas-bawah sesi: kontrol tunggal ponsel 0, ringkasan kolom sempit 2px (2 + 16 + 4 + 16 + 2 = 40, D-372), lain 4px. */
function bandPadding(fit: SessionFit): string {
    if (fit.singleControl) {
        return 'py-0';
    }

    return fit.summaryOnly ? 'py-0.5' : 'py-1';
}
