import { flushSync } from 'react-dom';

/** Kurva masuk animasi odontogram; nilainya sama dengan token `--odo-ease-enter` di odontogram.css (dikunci test). */
export const EASE_ENTER = 'cubic-bezier(0.22, 1, 0.36, 1)';

/** Durasi gerak tata letak (geser indikator pil, FLIP grafik saat panel probing buka/tutup), ms. */
export const LAYOUT_MOTION_MS = 420;

/** Durasi perubahan bentuk garis grafik (`MorphPath`), ms. */
export const MORPH_MS = 560;

export type OdontogramTransition =
    | 'open'
    | 'close'
    | 'next'
    | 'prev'
    | 'jaw'
    | 'probe';

export function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/**
 * Transisi odontogram lewat View Transitions API (tanpa paket): atribut `data-odo-transition` di <html> memilih nama
 * transisi (CSS di odontogram.css) — gigi "hero" tumbuh dari grafik ke layar detail dan menyusut kembali; pindah gigi = geser
 * vertikal. Tanpa dukungan API atau saat `prefers-reduced-motion`, state langsung berganti.
 */
export function runOdontogramTransition(
    kind: OdontogramTransition,
    update: () => void,
    origin?: { x: number; y: number },
): Promise<void> {
    const root = document.documentElement;

    if (
        prefersReducedMotion() ||
        typeof document.startViewTransition !== 'function'
    ) {
        update();

        return Promise.resolve();
    }

    if (origin !== undefined) {
        root.style.setProperty('--odo-origin', `${origin.x}% ${origin.y}%`);
    }

    root.dataset.odoTransition = kind;
    const transition = document.startViewTransition(() => flushSync(update));

    return transition.finished
        .catch(() => undefined)
        .finally(() => {
            delete root.dataset.odoTransition;
        });
}
