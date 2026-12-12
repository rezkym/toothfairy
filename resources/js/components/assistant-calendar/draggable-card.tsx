import { useDraggable } from '@dnd-kit/core';
import type { ComponentProps, Ref } from 'react';
import { AppointmentCard } from '@/components/assistant-calendar/appointment-card';
import type { DragTarget } from '@/components/assistant-calendar/calendar-drag';
import { cn } from '@/lib/utils';

type DraggableCardProps = Omit<
    ComponentProps<typeof AppointmentCard>,
    'dragProps' | 'ref'
> & {
    dragId: string;
    dragData: DragTarget;
    /** Kontrol tunggal setinggi pita 40px di ponsel (domains/08-assistant-calendar/ui.md §6.2). */
    fillHeight: boolean;
    ref: Ref<HTMLButtonElement>;
};

/**
 * Kotak janji temu yang bisa diambil (domains/08-assistant-calendar/ui-calendar-grid.md §3.6): sensor `@dnd-kit` hanya untuk kotak `can_drag`. Kotak asal tidak
 * bergerak (tanpa `transform`); yang bergerak adalah hantu `DragOverlay` di grid. Dari atribut `@dnd-kit` hanya
 * `aria-describedby` (instruksi) yang dipakai: peran dan `tabIndex` tetap milik tombol (roving), tanpa `aria-roledescription`
 * berbahasa Inggris.
 */
export function DraggableCard({
    dragId,
    dragData,
    fillHeight,
    ref,
    ...props
}: DraggableCardProps) {
    const canDrag = props.appointment.can_drag;
    const { setNodeRef, setActivatorNodeRef, listeners, attributes } =
        useDraggable({ id: dragId, data: dragData, disabled: !canDrag });

    return (
        <div className={cn('min-w-0 flex-1', fillHeight && 'h-full')}>
            <AppointmentCard
                {...props}
                fill={fillHeight}
                ref={(element) => {
                    setNodeRef(element);
                    setActivatorNodeRef(element);

                    if (typeof ref === 'function') {
                        ref(element);
                    }
                }}
                dragProps={
                    canDrag
                        ? {
                              ...listeners,
                              'aria-describedby':
                                  attributes['aria-describedby'],
                          }
                        : undefined
                }
            />
        </div>
    );
}
