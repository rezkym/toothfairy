import { useEffect, useRef, useState } from 'react';

import type { WizardStep } from '@/types/assistant-calendar';

/**
 * Pergantian langkah wizard (design/04 §15.5, 02 §10): isi lama memudar keluar → isi baru memudar masuk, tanpa
 * skeleton. Isi baru dipasang saat animasi keluar selesai; tanpa animasi (reduced motion, `animate-none`) langsung ganti.
 * Sesudah ganti, fokus pindah ke judul langkah (`h3`).
 */
export function useStepTransition(initialStep: WizardStep) {
    const [shownStep, setShownStep] = useState(initialStep);
    const [targetStep, setTargetStep] = useState(initialStep);
    const contentRef = useRef<HTMLDivElement>(null);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const hasMovedRef = useRef(false);
    const isLeaving = targetStep !== shownStep;

    useEffect(() => {
        if (!isLeaving) {
            return;
        }

        const element = contentRef.current;
        const animation =
            element === null ? 'none' : getComputedStyle(element).animationName;

        if (animation === 'none' || animation === '') {
            setShownStep(targetStep);
        }
    }, [isLeaving, targetStep]);

    useEffect(() => {
        if (hasMovedRef.current) {
            headingRef.current?.focus();
        }
    }, [shownStep]);

    return {
        shownStep,
        targetStep,
        isLeaving,
        contentRef,
        headingRef,
        goTo: (step: WizardStep) => {
            hasMovedRef.current = true;
            setTargetStep(step);
        },
        onAnimationEnd: () => {
            if (isLeaving) {
                setShownStep(targetStep);
            }
        },
    };
}
