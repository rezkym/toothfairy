import { useRef, useState } from 'react';
import type { RefObject } from 'react';

import type { ArchJaw } from '@/components/odontogram/odontogram-arch';
import { clinicalToothOrder } from '@/components/odontogram/periodontal-data';
import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import {
    runOdontogramTransition,
    prefersReducedMotion,
} from '@/components/odontogram/odontogram-transition';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';

/** Lama animasi keluar panel probing (CSS `odo-probe-out`, odontogram.css). */
const PROBING_EXIT_MS = 360;

/**
 * Sesi panel probing: membuka (dari grafik atau dari layar detail lewat transisi), pindah gigi sesuai urutan klinis,
 * menutup (animasi keluar lalu dilepas, fokus ke pil "Ringkasan"). Selama probing grafik menampilkan SISI MULUT gigi aktif
 * di kedua rahang (8 gigi per baris, gigi lebih besar); pilihan rahang sebelumnya dipulihkan saat panel ditutup, Atas/Bawah
 * manual tetap bisa dipilih dan mengikuti gigi aktif.
 */
export function useProbingSession({
    stage,
    mode,
    order,
    jaw,
    setJaw,
    detailOpen,
    dismissDetail,
    flush,
    resetSaveState,
}: {
    stage: RefObject<HTMLDivElement | null>;
    mode: OdontogramMode;
    /** Urutan klinis mode aktif tanpa gigi hilang. */
    order: number[];
    jaw: ArchJaw;
    setJaw: (jaw: ArchJaw) => void;
    detailOpen: boolean;
    dismissDetail: () => void;
    flush: () => void;
    resetSaveState: () => void;
}) {
    const [tooth, setTooth] = useState<number | null>(null);
    const [closing, setClosing] = useState(false);
    const jawBefore = useRef<ArchJaw>('both');
    const modeOrder = clinicalToothOrder(mode);

    // Jenis gigi berganti: gigi probing yang tidak ada di jenis baru diganti gigi pertama jenis baru.
    if (tooth !== null && !modeOrder.includes(tooth)) {
        setTooth(modeOrder[0]);
    }

    function show(target: number) {
        if (tooth === null || closing) {
            jawBefore.current = jaw;
        }

        setJaw('both');
        dismissDetail();
        setClosing(false);
        setTooth(target);
        resetSaveState();
    }

    function finishClosing() {
        setTooth(null);
        setClosing(false);
        setJaw(jawBefore.current);
        document
            .querySelector<HTMLElement>(
                '[data-test="odontogram-view-overview"] input',
            )
            ?.focus();
    }

    return {
        tooth,
        closing,
        /** Gigi yang ditegaskan di grafik (lepas saat panel mulai keluar agar grafik kembali bersamaan). */
        focusedTooth: closing ? null : tooth,
        open: (target: number) => {
            if (detailOpen) {
                void runOdontogramTransition('probe', () => show(target));

                return;
            }

            show(target);
            stage.current?.scrollIntoView?.({
                block: 'start',
                behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            });
        },
        move: (step: 1 | -1) => {
            if (tooth === null) {
                return;
            }

            flush();
            const next = order[order.indexOf(tooth) + step];

            if (next === undefined) {
                return;
            }

            const manualJawChanges =
                jaw !== 'both' && jaw !== toothInfo(next).jaw;
            const update = () => {
                if (manualJawChanges) {
                    setJaw(toothInfo(next).jaw);
                }

                setTooth(next);
                resetSaveState();
            };

            // Pindah sisi mulut (11 → 21, 31 → 41) atau rahang manual = isi grafik berganti → transisi halus.
            if (
                toothInfo(tooth).side !== toothInfo(next).side ||
                manualJawChanges
            ) {
                void runOdontogramTransition('jaw', update);
            } else {
                update();
            }
        },
        close: () => {
            flush();
            setClosing(true);
            window.setTimeout(
                finishClosing,
                prefersReducedMotion() ? 0 : PROBING_EXIT_MS,
            );
        },
    };
}
