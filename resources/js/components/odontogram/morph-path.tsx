import { useLayoutEffect, useRef } from 'react';
import type { SVGProps } from 'react';

const NUMBER = /-?\d+(?:\.\d+)?/g;
const MORPH_MS = 560;

/** Kurva "pindah" token animasi (cubic-bezier(0.4, 0, 0.2, 1) didekati ease-in-out kubik). */
const ease = (t: number) =>
    t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2;

const numbersOf = (d: string) => (d.match(NUMBER) ?? []).map(Number);

function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/**
 * `<path>` yang berubah bentuk halus saat `d` berganti:
 * angka-angka path diinterpolasi per frame (rAF) langsung di atribut, tanpa render ulang React. Hanya bila susunan perintah
 * path sama; selain itu (dan dengan `prefers-reduced-motion`) langsung ke bentuk baru.
 */
export function MorphPath({
    d,
    ...props
}: SVGProps<SVGPathElement> & { d: string }) {
    const ref = useRef<SVGPathElement>(null);
    const shown = useRef(d);

    useLayoutEffect(() => {
        const element = ref.current;
        const from = numbersOf(shown.current);
        const to = numbersOf(d);
        const template = d.split(NUMBER);

        if (
            element === null ||
            shown.current === d ||
            from.length !== to.length ||
            prefersReducedMotion()
        ) {
            shown.current = d;

            return;
        }

        const start = performance.now();
        let frame = 0;
        const step = (now: number) => {
            const progress = Math.min(1, (now - start) / MORPH_MS);
            const t = ease(progress);
            const value = template
                .map((part, index) =>
                    index < to.length
                        ? `${part}${Math.round((from[index] + (to[index] - from[index]) * t) * 10) / 10}`
                        : part,
                )
                .join('');

            shown.current = progress < 1 ? value : d;
            element.setAttribute('d', shown.current);

            if (progress < 1) {
                frame = requestAnimationFrame(step);
            }
        };

        element.setAttribute('d', shown.current);
        frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
    }, [d]);

    return <path ref={ref} d={d} {...props} />;
}
