import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';

/** Arah panah → langkah gigi sebaris (kiri/kanan) atau pindah baris (atas/bawah). */
const SIDE_STEP: Record<string, number> = { ArrowRight: 1, ArrowLeft: -1 };
const ROW_STEP: Record<string, number> = { ArrowDown: 1, ArrowUp: -1 };

/**
 * Roving tabindex grafik: satu gigi di urutan tab, panah kiri/kanan pindah gigi, panah atas/bawah pindah baris pada
 * posisi sepadan. Gigi aktif jatuh ke `heroTooth` (gigi yang terakhir dibuka) bila gigi aktif hilang dari grafik.
 */
export function useArchRovingFocus(
    rowTeeth: number[][],
    heroTooth: number | null,
) {
    const order = rowTeeth.flat();
    const [active, setActive] = useState(order[0]);
    const buttons = useRef(new Map<number, HTMLButtonElement>());
    const current = order.includes(active)
        ? active
        : heroTooth !== null && order.includes(heroTooth)
          ? heroTooth
          : order[0];

    function focus(next: number | undefined) {
        if (next !== undefined) {
            setActive(next);
            buttons.current.get(next)?.focus();
        }
    }

    function moveAlongRow(event: KeyboardEvent, tooth: number) {
        event.preventDefault();
        focus(order[order.indexOf(tooth) + SIDE_STEP[event.key]]);
    }

    function moveAcrossRows(event: KeyboardEvent, tooth: number) {
        const rowIndex = rowTeeth.findIndex((teeth) => teeth.includes(tooth));
        const target = rowTeeth[rowIndex + ROW_STEP[event.key]];

        if (target === undefined) {
            return;
        }

        event.preventDefault();
        const index = rowTeeth[rowIndex].indexOf(tooth);
        const ratio = index / Math.max(1, rowTeeth[rowIndex].length - 1);

        focus(target[Math.round(ratio * (target.length - 1))]);
    }

    return {
        current,
        setActive,
        registerButton(tooth: number, element: HTMLButtonElement | null) {
            if (element === null) {
                buttons.current.delete(tooth);
            } else {
                buttons.current.set(tooth, element);
            }
        },
        onKeyDown(event: KeyboardEvent<HTMLButtonElement>, tooth: number) {
            if (event.key in SIDE_STEP) {
                moveAlongRow(event, tooth);
            } else if (event.key in ROW_STEP) {
                moveAcrossRows(event, tooth);
            }
        },
    };
}
