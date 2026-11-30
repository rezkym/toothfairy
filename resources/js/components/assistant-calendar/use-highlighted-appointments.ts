import { useEffect, useState } from 'react';

/** Lama sorot "Baru" pada kartu hasil panel. */
const HIGHLIGHT_MS = 30_000;

type HighlightedAppointments = {
    ids: ReadonlySet<number>;
    /** Menyorot satu pendaftaran (id dari `onChanged(highlightAppointmentId)` panel walk-in). */
    highlight: (id: number) => void;
};

/**
 * Sorot "Baru" (D-312 U5, keputusan orchestrator K #9): hanya pendaftaran yang disebut panel lewat
 * `onChanged(highlightAppointmentId)` (walk-in sendiri). Pendaftaran yang muncul dari reload periodik tidak disorot.
 * Sorot hilang sendiri setelah 30 detik.
 */
export function useHighlightedAppointments(): HighlightedAppointments {
    const [ids, setIds] = useState<ReadonlySet<number>>(new Set());

    useEffect(() => {
        if (ids.size === 0) {
            return;
        }

        const timer = setTimeout(() => setIds(new Set()), HIGHLIGHT_MS);

        return () => clearTimeout(timer);
    }, [ids]);

    return {
        ids,
        highlight: (id) => setIds((current) => new Set([...current, id])),
    };
}
