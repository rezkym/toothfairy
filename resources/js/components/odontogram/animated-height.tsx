import { useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';

/** Bantalan (px) agar bayangan dan cincin fokus isi tidak terpotong `overflow-hidden` (sama dengan `-m-1`/`p-1`). */
const EDGE_PAD_PX = 8;

/** Tinggi panel beranimasi halus mengikuti isi tingkat aktif (tanpa ResizeObserver, tinggi mengikuti isi). */
export function AnimatedHeight({ children }: { children: ReactNode }) {
    const inner = useRef<HTMLDivElement>(null);
    const [height, setHeight] = useState<number | undefined>(undefined);

    useLayoutEffect(() => {
        const element = inner.current;

        if (element === null || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() =>
            setHeight(element.offsetHeight),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return (
        <div
            className="-m-1 overflow-hidden transition-[height] duration-(--odo-duration-panel) ease-(--odo-ease-enter) motion-reduce:transition-none"
            style={{
                height: height === undefined ? undefined : height + EDGE_PAD_PX,
            }}
        >
            <div ref={inner} className="p-1">
                {children}
            </div>
        </div>
    );
}
