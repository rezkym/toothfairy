import type { ReactNode, Ref } from 'react';
import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import { DraggableCard } from '@/components/assistant-calendar/draggable-card';
import type { SessionFit } from '@/components/assistant-calendar/calendar-geometry';
import { PendingAppointmentCard } from '@/components/assistant-calendar/pending-appointment-card';
import type { InsertMark } from '@/components/assistant-calendar/session-block';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import type { ApproveTarget } from '@/components/assistant-calendar/panels/use-approve-appointment';
import { cn } from '@/lib/utils';
import type {
    CalendarSession,
    CalendarSessionBox,
} from '@/types/assistant-calendar';

type SessionBoxRowProps = {
    box: CalendarSessionBox;
    index: number;
    fit: SessionFit;
    insertMark: InsertMark | null;
    /** Label kiri, hanya di baris kotak pertama (D-372). */
    sideLabel: ReactNode;
    /** Tombol teks sebaris, hanya di baris kotak tampil terakhir. */
    inlineChip: ReactNode;
    session: CalendarSession;
    columnKey: string;
    range: string;
    showStatus: boolean;
    variant: BoxVariant;
    phone: boolean;
    /** Roving tabindex: 0 untuk kotak aktif, -1 untuk lainnya. */
    tabIndex: 0 | -1;
    isOpen: boolean;
    isNew: boolean;
    isDragSource: boolean;
    cardRef: Ref<HTMLButtonElement>;
    onOpen: (trigger: HTMLElement) => void;
    onReject: (target: RejectTarget, trigger: HTMLElement) => void;
    onApprove: (target: ApproveTarget, trigger: HTMLElement) => void;
};

/**
 * Satu baris kotak di pita sesi (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, §3.6): garis sisip drag, label kiri (kotak pertama), kotak menunggu atau
 * kotak berantrean yang bisa di-drag, dan tombol teks sebaris (kotak terakhir).
 */
export function SessionBoxRow({
    box,
    index,
    fit,
    insertMark,
    sideLabel,
    inlineChip,
    session,
    columnKey,
    range,
    showStatus,
    variant,
    phone,
    tabIndex,
    isOpen,
    isNew,
    isDragSource,
    cardRef,
    onOpen,
    onReject,
    onApprove,
}: SessionBoxRowProps) {
    const key = `${columnKey}:${box.id}`;

    return (
        <div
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
                        insertMark.edge === 'before' ? '-top-1' : '-bottom-1',
                    )}
                />
            )}
            {sideLabel}
            {box.is_pending ? (
                <div className="min-w-0 flex-1">
                    <PendingAppointmentCard
                        ref={cardRef}
                        pending={box}
                        range={range}
                        cardPx={fit.cardPx[index] ?? null}
                        showStatus={showStatus}
                        isOpen={isOpen}
                        tabIndex={tabIndex}
                        variant={variant}
                        phone={phone}
                        onOpen={onOpen}
                        onReject={onReject}
                        onApprove={onApprove}
                    />
                </div>
            ) : (
                <DraggableCard
                    ref={cardRef}
                    dragId={`box:${key}`}
                    dragData={{ columnKey, session }}
                    appointment={box}
                    isOpen={isOpen}
                    isNew={isNew}
                    isDragSource={isDragSource}
                    tabIndex={tabIndex}
                    variant={variant}
                    phone={phone}
                    fillHeight={fit.singleControl}
                    cardPx={fit.cardPx[index] ?? null}
                    showStatus={showStatus}
                    onOpen={onOpen}
                />
            )}
            {inlineChip}
        </div>
    );
}
