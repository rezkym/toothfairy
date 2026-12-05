import { useLayoutEffect, useRef } from 'react';
import type { RefObject } from 'react';

import {
    EASE_ENTER,
    LAYOUT_MOTION_MS,
    prefersReducedMotion,
} from '@/components/odontogram/odontogram-transition';

/** Kartu panel yang menjadi acuan posisi (kontrak DOM yang dibaca grafik). */
const STAGE_SELECTOR = '[data-odo-stage]';

/** Batas tunggu ukuran akhir; bila ukuran ternyata tidak berubah, animasi tertunda dibatalkan (ms). */
const FLIP_SETTLE_MS = 800;

/** Selisih lebar (px) yang dianggap tidak berubah. */
const WIDTH_TOLERANCE_PX = 2;

type Box = { left: number; top: number; width: number; height: number };

/** Kotak grafik relatif terhadap kartu: pergeseran halaman di atas kartu tidak membuat titik awal meleset. */
function measureBox(element: HTMLElement, reference: Element): Box {
    const rect = element.getBoundingClientRect();
    const origin = reference.getBoundingClientRect();

    return {
        left: rect.left - origin.left,
        top: rect.top - origin.top,
        width: rect.width,
        height: rect.height,
    };
}

/** Selama menyusut, wadah tidak memotong (grafik ukuran lama sempat lebih lebar dari kolom barunya). */
function animateFromPrevious(
    element: HTMLElement,
    scroller: HTMLElement | null,
    previous: Box,
    box: Box,
) {
    // Skala terkecil dari rasio lebar/tinggi: proporsi jarak antargigi berbeda di kedua tata letak, jadi
    // skala lebar saja akan melampaui batas kartu.
    const scale = Math.min(
        previous.width / box.width,
        previous.height / Math.max(1, box.height),
    );
    const restore = () => scroller?.style.removeProperty('overflow');

    scroller?.style.setProperty('overflow', 'visible');

    const animation = element.animate(
        [
            {
                transformOrigin: 'top left',
                transform: `translate(${previous.left - box.left}px, ${previous.top - box.top}px) scale(${scale})`,
            },
            { transformOrigin: 'top left', transform: 'none' },
        ],
        { duration: LAYOUT_MOTION_MS, easing: EASE_ENTER },
    );

    animation.onfinish = restore;
    animation.oncancel = restore;
}

/**
 * HANYA saat panel probing dibuka/ditutup, grafik menyusut/membesar halus dari posisi lamanya (FLIP, transform saja).
 * Penyesuaian ukuran lain (muat awal, ubah ukuran jendela) langsung, tanpa animasi. Isi grafik berganti
 * (rahang/kuadran/mode) → animasi muncul bawaan saja, bukan menyusut dari bentuk lama.
 */
export function useArchFlip(
    inner: RefObject<HTMLDivElement | null>,
    scroller: RefObject<HTMLDivElement | null>,
    focused: boolean,
    contentKey: string,
) {
    const lastBox = useRef<Box | null>(null);
    const lastFocused = useRef(focused);
    const pendingFlip = useRef(false);
    const lastContent = useRef(contentKey);

    useLayoutEffect(() => {
        const element = inner.current;
        const reference = element?.closest(STAGE_SELECTOR);

        if (element == null || reference == null) {
            return;
        }

        if (lastContent.current !== contentKey) {
            lastContent.current = contentKey;
            lastFocused.current = focused;
            pendingFlip.current = false;
            lastBox.current = null;
        }

        if (lastFocused.current !== focused) {
            lastFocused.current = focused;
            pendingFlip.current = true;
            window.setTimeout(
                () => (pendingFlip.current = false),
                FLIP_SETTLE_MS,
            );
        }

        const box = measureBox(element, reference);
        const frameWidth = scroller.current?.clientWidth ?? box.width;

        // Keadaan antara: kolom sudah berubah tetapi skala belum diukur ulang (grafik lama meluap) → tunggu ukuran akhir.
        if (box.width > frameWidth + WIDTH_TOLERANCE_PX) {
            return;
        }

        const previous = lastBox.current;

        if (!pendingFlip.current) {
            lastBox.current = box;

            return;
        }

        // Menunggu ukuran akhir (skala/jarak gigi belum diukur ulang).
        if (
            previous !== null &&
            Math.abs(previous.width - box.width) < WIDTH_TOLERANCE_PX
        ) {
            return;
        }

        pendingFlip.current = false;
        lastBox.current = box;

        if (
            previous === null ||
            box.width === 0 ||
            typeof element.animate !== 'function' ||
            prefersReducedMotion()
        ) {
            return;
        }

        animateFromPrevious(element, scroller.current, previous, box);
    });
}
