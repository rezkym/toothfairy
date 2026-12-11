import { useEffect, useRef, useState } from 'react';

import type { WizardStep } from '@/types/assistant-calendar';

/**
 * Pergantian langkah wizard (domains/08-assistant-calendar/ui-panels.md §3.11, design/02-design-tokens.md §10): isi lama memudar keluar → isi baru memudar masuk, tanpa
 * skeleton. Isi baru dipasang saat animasi keluar selesai; tanpa animasi (reduced motion, `animate-none`) langsung ganti.
 * Sesudah ganti, fokus pindah ke judul langkah (`h3`) atau ke elemen yang diminta.
 */
export function useStepTransition(initialStep: WizardStep) {
    const [shownStep, setShownStep] = useState(initialStep);
    const [targetStep, setTargetStep] = useState(initialStep);
    const contentRef = useRef<HTMLDivElement>(null);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const hasMovedRef = useRef(false);
    const focusTargetRef = useRef<string | null>(null);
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
        if (!hasMovedRef.current) {
            return;
        }

        const target =
            focusTargetRef.current === null
                ? null
                : document.getElementById(focusTargetRef.current);
        focusTargetRef.current = null;
        (target ?? headingRef.current)?.focus();
    }, [shownStep]);

    return {
        shownStep,
        targetStep,
        isLeaving,
        contentRef,
        headingRef,
        /** `focusElementId`: fokus ke elemen itu (mis. field galat) sesudah ganti, bukan ke judul langkah. */
        goTo: (step: WizardStep, focusElementId: string | null = null) => {
            hasMovedRef.current = true;
            focusTargetRef.current = focusElementId;
            setTargetStep(step);
        },
        onAnimationEnd: () => {
            if (isLeaving) {
                setShownStep(targetStep);
            }
        },
    };
}
