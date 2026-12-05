import { useLayoutEffect, useRef } from 'react';
import type { RefObject } from 'react';

import {
    EASE_ENTER,
    LAYOUT_MOTION_MS,
    prefersReducedMotion,
} from '@/components/odontogram/odontogram-transition';

/** Garis indikator `underline`: tebal dan jarak dari tepi bawah label aktif (px). */
const UNDERLINE_PX = 2;
const UNDERLINE_OFFSET_PX = 8;

/**
 * Indikator aktif yang meluncur: satu elemen latar di belakang teks pil aktif. Posisi diukur dari pil yang
 * bertanda `data-pill-active="true"`; perpindahan dianimasikan dengan transform saja (FLIP via Web Animations API).
 */
export function useSlidingIndicator(
    container: RefObject<HTMLElement | null>,
    activeKey: string,
    /** `underline` = garis 2px di bawah label aktif (kontrol sekunder), bukan isian pil. */
    shape: 'fill' | 'underline' = 'fill',
) {
    const indicator = useRef<HTMLSpanElement>(null);
    const last = useRef<{ x: number; width: number } | null>(null);

    useLayoutEffect(() => {
        const root = container.current;
        const element = indicator.current;

        if (root === null || element === null) {
            return;
        }

        const place = (animate: boolean) => {
            const active = root.querySelector<HTMLElement>(
                '[data-pill-active="true"]',
            );

            if (active === null) {
                element.style.opacity = '0';

                return;
            }

            const x = active.offsetLeft;
            const width = active.offsetWidth;
            const previous = last.current;

            element.style.opacity = '1';
            element.style.width = `${width}px`;
            element.style.height =
                shape === 'fill'
                    ? `${active.offsetHeight}px`
                    : `${UNDERLINE_PX}px`;
            element.style.top =
                shape === 'fill'
                    ? `${active.offsetTop}px`
                    : `${active.offsetTop + active.offsetHeight - UNDERLINE_OFFSET_PX}px`;
            element.style.transform = `translateX(${x}px)`;
            last.current = { x, width };

            if (
                animate &&
                previous !== null &&
                !prefersReducedMotion() &&
                typeof element.animate === 'function' &&
                (previous.x !== x || previous.width !== width)
            ) {
                element.animate(
                    [
                        {
                            transform: `translateX(${previous.x}px) scaleX(${previous.width / width})`,
                        },
                        { transform: `translateX(${x}px) scaleX(1)` },
                    ],
                    { duration: LAYOUT_MOTION_MS, easing: EASE_ENTER },
                );
            }
        };

        place(true);

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() => place(false));
        observer.observe(root);

        return () => observer.disconnect();
    }, [container, activeKey, shape]);

    return indicator;
}
