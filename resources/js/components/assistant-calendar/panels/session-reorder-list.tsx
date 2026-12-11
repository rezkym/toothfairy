import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent, UniqueIdentifier } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { ChevronDown, ChevronUp, GripVertical } from 'lucide-react';
import { useEffect, useRef } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { CalendarAppointment } from '@/types/assistant-calendar';

type Direction = 'up' | 'down';

/** Kotak yang ikut urut ulang (`can_reorder`); kotak lain tetap di posisinya (domains/08-assistant-calendar/ui-panels.md §3.9). */
export function isReorderable(box: CalendarAppointment): boolean {
    return box.can_reorder;
}

/**
 * Susunan tampil mode "Atur urutan": slot kotak tetap tidak berubah, slot kotak yang bisa diurutkan diisi menurut
 * `order` (salinan saat mode dibuka).
 */
export function arrange(
    boxes: CalendarAppointment[],
    order: number[],
): CalendarAppointment[] {
    const byId = new Map(boxes.map((box) => [box.id, box]));
    let next = 0;

    return boxes.map((box) => {
        if (!isReorderable(box)) {
            return box;
        }

        const id = order[next];
        next += 1;

        return byId.get(id) ?? box;
    });
}

function focusMoveButton(id: number, direction: Direction): void {
    const opposite: Direction = direction === 'up' ? 'down' : 'up';
    const button = (dir: Direction) =>
        document.querySelector<HTMLButtonElement>(
            `[data-test="session-reorder-${dir}-${id}"]`,
        );
    const target = button(direction);

    (target && !target.disabled ? target : button(opposite))?.focus();
}

/**
 * Daftar mode "Atur urutan" panel daftar sesi (domains/08-assistant-calendar/ui-panels.md §3.9, D-317 (iv); pola antrean di domains/05-queue/ui.md §3): pegangan drag
 * `@dnd-kit/sortable` (pointer + keyboard) dan tombol "Naikkan/Turunkan {nama}"; fokus mengikuti baris yang dipindah;
 * pengumuman `aria-live` sama dengan antrean. Nilai `transform`/`transition` dari `@dnd-kit` lewat `style` (D-316 (d)).
 */
export function SessionReorderList({
    boxes,
    order,
    label,
    disabled,
    onOrderChange,
    onAnnounce,
}: {
    boxes: CalendarAppointment[];
    order: number[];
    label: string;
    disabled: boolean;
    onOrderChange: (next: number[]) => void;
    onAnnounce: (message: string) => void;
}) {
    const pendingFocus = useRef<{ id: number; direction: Direction } | null>(
        null,
    );
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    const nameOf = (id: UniqueIdentifier) =>
        boxes.find((box) => box.id === id)?.patient_name ?? '';
    const positionOf = (id: UniqueIdentifier) => order.indexOf(Number(id)) + 1;

    useEffect(() => {
        const target = pendingFocus.current;

        if (target === null) {
            return;
        }

        pendingFocus.current = null;
        focusMoveButton(target.id, target.direction);
    }, [order]);

    function apply(next: number[], id: number): void {
        onOrderChange(next);
        onAnnounce(
            PANEL_TEXT.sessionList.moved(
                nameOf(id),
                next.indexOf(id) + 1,
                next.length,
            ),
        );
    }

    function move(id: number, direction: Direction): void {
        const from = order.indexOf(id);
        const to = from + (direction === 'up' ? -1 : 1);
        pendingFocus.current = { id, direction };
        apply(arrayMove(order, from, to), id);
    }

    function onDragEnd({ active, over }: DragEndEvent): void {
        if (over === null || active.id === over.id) {
            return;
        }

        const id = Number(active.id);
        apply(
            arrayMove(order, order.indexOf(id), order.indexOf(Number(over.id))),
            id,
        );
    }

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            onDragEnd={onDragEnd}
            accessibility={{
                screenReaderInstructions: {
                    draggable: PANEL_TEXT.sessionList.dragInstructions,
                },
                announcements: {
                    onDragStart: ({ active }) =>
                        PANEL_TEXT.sessionList.dragStart(
                            nameOf(active.id),
                            positionOf(active.id),
                        ),
                    onDragOver: ({ over }) =>
                        over === null
                            ? undefined
                            : PANEL_TEXT.sessionList.dragOver(
                                  positionOf(over.id),
                              ),
                    // Urutan baru diumumkan `onAnnounce` (wilayah aria-live panel, sama antrean, domains/05-queue/ui.md §3).
                    onDragEnd: () => undefined,
                    onDragCancel: ({ active }) =>
                        PANEL_TEXT.sessionList.dragCancel(nameOf(active.id)),
                },
            }}
        >
            <SortableContext
                items={order}
                strategy={verticalListSortingStrategy}
            >
                <ol aria-label={label} className="grid gap-2">
                    {arrange(boxes, order).map((box) =>
                        isReorderable(box) ? (
                            <SortableRow
                                key={box.id}
                                box={box}
                                index={order.indexOf(box.id)}
                                count={order.length}
                                disabled={disabled}
                                onMove={(direction) => move(box.id, direction)}
                            />
                        ) : (
                            <li
                                key={box.id}
                                data-appointment-id={box.id}
                                className="flex min-h-11 items-center gap-2 rounded-sm bg-muted px-3 py-1.5 text-sm"
                            >
                                <span className="font-semibold tabular-nums">
                                    {box.queue_number}
                                </span>
                                <span className="min-w-0 flex-1 truncate font-semibold">
                                    {box.patient_name}
                                </span>
                                <span className="shrink-0 text-xs text-muted-foreground">
                                    {PANEL_TEXT.sessionList.fixed}
                                </span>
                            </li>
                        ),
                    )}
                </ol>
            </SortableContext>
        </DndContext>
    );
}

function SortableRow({
    box,
    index,
    count,
    disabled,
    onMove,
}: {
    box: CalendarAppointment;
    index: number;
    count: number;
    disabled: boolean;
    onMove: (direction: Direction) => void;
}) {
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: box.id, disabled });

    return (
        <li
            ref={setNodeRef}
            data-appointment-id={box.id}
            // Pengecualian 05-code-style-react.md §4.4 (D-316 (d)): hanya transform/transition hasil @dnd-kit.
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn(
                'flex min-h-11 items-center gap-1 rounded-sm border border-border bg-card py-1 pr-1 text-sm',
                isDragging && 'relative z-10 shadow-float',
            )}
        >
            <button
                ref={setActivatorNodeRef}
                type="button"
                aria-label={PANEL_TEXT.sessionList.dragHandle(box.patient_name)}
                className="flex size-11 shrink-0 cursor-grab items-center justify-center rounded-sm text-muted-foreground outline-none focus-visible:outline-2 focus-visible:outline-ring focus-visible:outline-solid active:cursor-grabbing md:size-8"
                {...attributes}
                {...listeners}
            >
                <GripVertical aria-hidden className="size-4" />
            </button>
            <span className="font-semibold tabular-nums">
                {box.queue_number}
            </span>
            <span className="min-w-0 flex-1 truncate font-semibold">
                {box.patient_name}
            </span>
            {(['up', 'down'] as const).map((direction) => {
                const Icon = direction === 'up' ? ChevronUp : ChevronDown;
                const atEdge =
                    direction === 'up' ? index === 0 : index === count - 1;

                return (
                    <Button
                        key={direction}
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-11 shrink-0 md:size-8"
                        data-test={`session-reorder-${direction}-${box.id}`}
                        aria-label={
                            direction === 'up'
                                ? PANEL_TEXT.sessionList.moveUp(
                                      box.patient_name,
                                  )
                                : PANEL_TEXT.sessionList.moveDown(
                                      box.patient_name,
                                  )
                        }
                        disabled={atEdge || disabled}
                        onClick={() => onMove(direction)}
                    >
                        <Icon aria-hidden />
                    </Button>
                );
            })}
        </li>
    );
}
