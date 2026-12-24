import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

import PeriodontalController from '@/actions/App/Http/Controllers/Staff/PeriodontalController';
import { hasValue } from '@/components/odontogram/periodontal-data';
import type { PeriodontalMeasurement } from '@/components/odontogram/periodontal-data';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import { savedVersion } from '@/lib/clinical-version';

/** Jeda simpan otomatis setelah angka terakhir dipilih (ms). */
const AUTOSAVE_MS = 700;

/** Situs berisi satu gigi dalam bentuk body PUT `periodontal` (jalur B). */
function toSites(rows: PeriodontalMeasurement[], tooth: number) {
    return rows
        .filter((row) => row.tooth_number === tooth && hasValue(row))
        .map((row) => ({
            site: row.site,
            probing_depth_mm: row.probing_depth_mm,
            recession_mm: row.recession_mm,
            bleeding: row.bleeding,
            plaque: row.plaque,
            pus: row.pus,
            tartar: row.tartar,
        }));
}

/**
 * Ukuran periodontal draf dengan simpan otomatis per gigi: perubahan menunda kirim `AUTOSAVE_MS`, `flush` mengirim yang
 * tertunda sekarang (pindah gigi, tutup panel). Hanya props `odontogram_detail` yang dimuat ulang oleh server.
 */
export function usePeriodontalAutosave(
    visitId: number,
    initial: PeriodontalMeasurement[],
    initialVersions: { tooth_number: number; version: number }[],
) {
    const [measurements, setMeasurements] = useState(initial);
    // Versi yang dipegang layar (domains/06-clinical-records/spec.md §4.18): tidak pernah dibaca ulang dari props.
    const versions = useRef(
        new Map(initialVersions.map((row) => [row.tooth_number, row.version])),
    );
    const [saveState, setSaveState] = useState<ProbingSaveState>('idle');
    const latest = useRef(measurements);
    const timer = useRef<number | undefined>(undefined);
    const pendingTooth = useRef<number | null>(null);

    function save(tooth: number) {
        window.clearTimeout(timer.current);
        pendingTooth.current = null;

        router.put(
            PeriodontalController.update.url({ visit: visitId, tooth }),
            {
                base_version: versions.current.get(tooth) ?? 0,
                sites: toSites(latest.current, tooth),
            },
            {
                preserveScroll: true,
                preserveState: true,
                async: true,
                only: ['odontogram_detail'],
                onStart: () => setSaveState('saving'),
                onSuccess: (page) => {
                    const version = savedVersion(page, {
                        kind: 'periodontal',
                        visit_id: visitId,
                        tooth_number: tooth,
                        follow_up_id: null,
                    });

                    if (version !== null) {
                        versions.current.set(tooth, version);
                    }

                    setSaveState('saved');
                },
                onError: () => setSaveState('error'),
                onNetworkError: () => setSaveState('error'),
            },
        );
    }

    return {
        measurements,
        saveState,
        save,
        resetSaveState: () => setSaveState('idle'),
        flush: () => {
            if (pendingTooth.current !== null) {
                save(pendingTooth.current);
            }
        },
        change: (tooth: number, rows: PeriodontalMeasurement[]) => {
            const next = [
                ...latest.current.filter((row) => row.tooth_number !== tooth),
                ...rows,
            ];

            latest.current = next;
            setMeasurements(next);
            setSaveState('idle');
            pendingTooth.current = tooth;
            window.clearTimeout(timer.current);
            timer.current = window.setTimeout(() => save(tooth), AUTOSAVE_MS);
        },
    };
}
