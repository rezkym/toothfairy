import { useState } from 'react';
import type { RefObject } from 'react';

import { focusToothButton } from '@/components/odontogram/odontogram-style';
import { runOdontogramTransition } from '@/components/odontogram/odontogram-transition';

/** Titik asal zoom (persen dari panggung) = tengah elemen gigi relatif terhadap panggung. */
function zoomOrigin(stage: HTMLElement | null, element: HTMLElement) {
    const box = stage?.getBoundingClientRect();

    if (box === undefined) {
        return undefined;
    }

    const rect = element.getBoundingClientRect();

    return {
        x: ((rect.left + rect.width / 2 - box.left) / box.width) * 100,
        y: ((rect.top + rect.height / 2 - box.top) / box.height) * 100,
    };
}

/**
 * Layar detail gigi: klik gigi → zoom dari posisinya di grafik; skala nomor memindah gigi (maju/mundur sesuai urutan
 * `teeth`); kembali → gigi menyusut ke posisinya dan fokus kembali ke tombol gigi itu.
 */
export function useToothDetailSession(
    stage: RefObject<HTMLDivElement | null>,
    teeth: number[],
) {
    const [openTooth, setOpenTooth] = useState<number | null>(null);
    const [heroTooth, setHeroTooth] = useState<number | null>(null);

    function show(tooth: number) {
        setHeroTooth(tooth);
        setOpenTooth(tooth);
    }

    return {
        openTooth,
        heroTooth,
        /** Tutup layar detail tanpa transisi (dipakai saat panel probing menggantikannya). */
        dismiss: () => setOpenTooth(null),
        open: (tooth: number, element: HTMLElement) => {
            // Panggung detail mulai tepat di bawah top bar: digulir dulu agar titik asal dihitung dari posisi akhir.
            stage.current?.scrollIntoView?.({ block: 'start' });
            setHeroTooth(tooth);
            void runOdontogramTransition(
                'open',
                () => show(tooth),
                zoomOrigin(stage.current, element),
            );
        },
        switchTo: (tooth: number, focusScale: boolean) => {
            if (openTooth === null || tooth === openTooth) {
                return;
            }

            const kind =
                teeth.indexOf(tooth) > teeth.indexOf(openTooth)
                    ? 'next'
                    : 'prev';

            void runOdontogramTransition(kind, () => show(tooth)).then(() => {
                if (focusScale) {
                    document
                        .querySelector<HTMLElement>(
                            `[data-test="tooth-scale-${tooth}"]`,
                        )
                        ?.focus();
                }
            });
        },
        close: () => {
            const tooth = openTooth;

            void runOdontogramTransition('close', () =>
                setOpenTooth(null),
            ).then(() => {
                if (tooth !== null) {
                    focusToothButton(tooth);
                }
            });
        },
    };
}
