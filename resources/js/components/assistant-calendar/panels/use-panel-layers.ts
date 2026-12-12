import { useState } from 'react';

import type { CalendarPanelEntry } from '@/types/assistant-calendar';

export type PanelLayerEntry = {
    key: string;
    entry: CalendarPanelEntry;
    index: number;
    /** false = sedang beranimasi keluar; tetap dirender sampai animasinya selesai. */
    open: boolean;
};

function keyOf(entry: CalendarPanelEntry, index: number): string {
    return `${index}-${entry.type}`;
}

/**
 * Lapisan yang dirender: isi tumpukan (terbuka) + panel yang baru ditutup (beranimasi keluar, domains/08-assistant-calendar/ui.md §3.8). Panel
 * pada posisi dan jenis yang sama dianggap panel yang sama, sehingga state-nya (isian wizard) tidak hilang.
 */
export function usePanelLayers(stack: CalendarPanelEntry[]) {
    const [previousStack, setPreviousStack] = useState(stack);
    const [exiting, setExiting] = useState<PanelLayerEntry[]>([]);

    if (previousStack !== stack) {
        const kept = new Set(stack.map(keyOf));
        const closed = previousStack
            .map((entry, index) => ({
                key: keyOf(entry, index),
                entry,
                index,
                open: false,
            }))
            .filter((layer) => !kept.has(layer.key));
        setPreviousStack(stack);
        setExiting(closed);
    }

    const openLayers: PanelLayerEntry[] = stack.map((entry, index) => ({
        key: keyOf(entry, index),
        entry,
        index,
        open: true,
    }));

    return {
        layers: [...openLayers, ...exiting].sort((a, b) => a.index - b.index),
        removeExited: (key: string) =>
            setExiting((current) =>
                current.filter((layer) => layer.key !== key),
            ),
    };
}
