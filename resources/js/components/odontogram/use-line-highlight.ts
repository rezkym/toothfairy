import { useState } from 'react';
import type { PointerEvent } from 'react';

import { hitLine } from '@/components/odontogram/line-guide-items';
import type { DetailLine } from '@/components/odontogram/line-guide-items';

/**
 * Unsur garis yang disorot: hover (penunjuk) → fokus keyboard → disematkan (klik/tap; klik kedua melepas). Penunjuk di
 * garis gigi (`data-line-hit`) menyorot butir legenda; sentuhan tidak memicu hover.
 */
export function useLineHighlight() {
    const [hovered, setHovered] = useState<DetailLine | null>(null);
    const [focused, setFocused] = useState<DetailLine | null>(null);
    const [pinned, setPinned] = useState<DetailLine | null>(null);

    return {
        active: hovered ?? focused ?? pinned,
        pinned,
        hoverFromLine: (event: PointerEvent<HTMLElement>) => {
            if (event.pointerType !== 'touch') {
                setHovered(hitLine(event.target));
            }
        },
        clearHover: () => setHovered(null),
        itemHandlers: (line: DetailLine) => ({
            onPointerEnter: (event: PointerEvent<HTMLElement>) =>
                event.pointerType !== 'touch' && setHovered(line),
            onPointerLeave: () => setHovered(null),
            onFocus: () => setFocused(line),
            onBlur: () => setFocused(null),
            onClick: () => {
                setFocused(null);
                setPinned(pinned === line ? null : line);
            },
        }),
    };
}
