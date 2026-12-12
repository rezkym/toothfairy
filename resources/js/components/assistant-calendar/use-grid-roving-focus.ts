import { useRef, useState } from 'react';
import type { FocusEvent, KeyboardEvent } from 'react';

/**
 * Roving tabindex grid kalender (design/06-accessibility.md §Kalender asisten): satu kotak dalam urutan Tab; panah atas/bawah dalam kolom, kiri/kanan ke
 * kolom tetangga (kolom tanpa kotak dilewati), Home/End ke ujung kolom. `keysByColumn` = kunci kotak tampil per kolom.
 */
export function useGridRovingFocus(keysByColumn: string[][]) {
    const cardRefs = useRef(new Map<string, HTMLButtonElement>());
    const [focusedKey, setFocusedKey] = useState<string | null>(null);
    const allKeys = keysByColumn.flat();
    const activeKey =
        focusedKey !== null && allKeys.includes(focusedKey)
            ? focusedKey
            : (allKeys[0] ?? null);

    function registerCard(key: string) {
        return (element: HTMLButtonElement | null) => {
            if (element === null) {
                cardRefs.current.delete(key);
            } else {
                cardRefs.current.set(key, element);
            }
        };
    }

    function keyOf(element: EventTarget): string | null {
        for (const [key, card] of cardRefs.current) {
            if (card === element) {
                return key;
            }
        }

        return null;
    }

    function moveFocus(key: string): void {
        cardRefs.current.get(key)?.focus();
        setFocusedKey(key);
    }

    function targetKey(
        pressed: string,
        columnIndex: number,
        index: number,
    ): string | null {
        const keys = keysByColumn[columnIndex];

        switch (pressed) {
            case 'ArrowDown':
                return keys[Math.min(index + 1, keys.length - 1)];
            case 'ArrowUp':
                return keys[Math.max(index - 1, 0)];
            case 'Home':
                return keys[0];
            case 'End':
                return keys[keys.length - 1];
            case 'ArrowRight':
            case 'ArrowLeft': {
                const step = pressed === 'ArrowRight' ? 1 : -1;
                let position = columnIndex + step;

                // Kolom tanpa kotak dilewati; kotak terdekat = indeks sama, dibatasi panjang kolom tujuan.
                while (
                    position >= 0 &&
                    position < keysByColumn.length &&
                    keysByColumn[position].length === 0
                ) {
                    position += step;
                }

                const candidate = keysByColumn[position];

                return candidate === undefined
                    ? null
                    : candidate[Math.min(index, candidate.length - 1)];
            }
            default:
                return null;
        }
    }

    function onKeyDown(event: KeyboardEvent<HTMLElement>): void {
        const key = keyOf(event.target);

        if (key === null) {
            return;
        }

        const columnIndex = keysByColumn.findIndex((keys) =>
            keys.includes(key),
        );
        const target = targetKey(
            event.key,
            columnIndex,
            keysByColumn[columnIndex].indexOf(key),
        );

        if (target !== null) {
            event.preventDefault();
            moveFocus(target);
        }
    }

    function onFocus(event: FocusEvent<HTMLElement>): void {
        const key = keyOf(event.target);

        if (key !== null) {
            setFocusedKey(key);
        }
    }

    return { cardRefs, activeKey, registerCard, onKeyDown, onFocus };
}
