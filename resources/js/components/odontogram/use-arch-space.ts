import { useLayoutEffect, useRef, useState } from 'react';

import {
    MIN_VIEWPORT_SHARE,
    PHONE_BREAKPOINT_PX,
    VIEWPORT_BOTTOM_GAP_PX,
} from '@/components/odontogram/arch-layout';
import type { ArchSpace } from '@/components/odontogram/arch-layout';

/** Kolom kanvas dan sel panel probing di markup panel (kontrak DOM yang dibaca grafik). */
const CANVAS_SELECTOR = '[data-test="odontogram-canvas"]';
const PROBE_CELL_SELECTOR = '[data-odo-probe-cell]';

/**
 * Ruang untuk grafik (px) saat panel probing berbagi ruang: tinggi sel panel (tetap), bukan tinggi kanvas — kanvas
 * ikut membesar mengikuti grafik sehingga ukuran gigi bisa terus naik dan grafik melampaui panel.
 */
function probingRoom(element: HTMLElement): number | null {
    const canvas = element.closest<HTMLElement>(CANVAS_SELECTOR);

    if (canvas === null) {
        return null;
    }

    const cell = canvas.querySelector<HTMLElement>(PROBE_CELL_SELECTOR);

    return cell?.clientHeight || canvas.clientHeight;
}

/** Ruang grafik sekarang: lebar wadah, tinggi dari atas grafik sampai bawah layar, dan apakah layar ponsel. */
function measureSpace(element: HTMLElement, focused: boolean): ArchSpace {
    const top = element.getBoundingClientRect().top + window.scrollY;
    const room =
        (focused ? probingRoom(element) : null) ??
        window.innerHeight - top - VIEWPORT_BOTTOM_GAP_PX;

    return {
        width: element.clientWidth,
        height: Math.round(
            Math.max(room, window.innerHeight * MIN_VIEWPORT_SHARE),
        ),
        mobile: window.innerWidth < PHONE_BREAKPOINT_PX,
    };
}

const isSameSpace = (a: ArchSpace, b: ArchSpace) =>
    a.width === b.width && a.height === b.height && a.mobile === b.mobile;

/**
 * Ruang grafik (px): lebar wadah dan tinggi dari atas grafik sampai bawah layar (agar grafik terlihat tanpa gulir; bila
 * grafik jauh di bawah, minimal 40% tinggi layar). Diukur ulang saat ukuran layar/isi halaman berubah — bukan per frame.
 */
export function useArchSpace(dependency: unknown, focused = false) {
    const ref = useRef<HTMLDivElement>(null);
    const [space, setSpace] = useState<ArchSpace | null>(null);

    useLayoutEffect(() => {
        const element = ref.current;

        if (element === null) {
            return;
        }

        const measure = () => {
            const next = measureSpace(element, focused);

            setSpace((previous) =>
                previous !== null && isSameSpace(previous, next)
                    ? previous
                    : next,
            );
        };

        measure();
        window.addEventListener('resize', measure);
        // Isi di atas grafik bisa berubah (peringatan, font dimuat) → ukur ulang.
        const observer =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(measure);
        observer?.observe(document.body);
        // Lebar kolom grafik berubah saat panel probing berbagi ruang → ukur ulang dari wadahnya sendiri.
        observer?.observe(element);

        return () => {
            window.removeEventListener('resize', measure);
            observer?.disconnect();
        };
    }, [dependency, focused]);

    return [ref, space] as const;
}
