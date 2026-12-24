import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import PeriodontalController from '@/actions/App/Http/Controllers/Staff/PeriodontalController';
import { hasValue } from '@/components/odontogram/periodontal-data';
import type { PeriodontalMeasurement } from '@/components/odontogram/periodontal-data';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import type { SaveQueue } from '@/components/odontogram/save-queue';
import { savedVersion, UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';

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
 * tertunda sekarang (pindah gigi, tutup panel, panel dilepas). Hanya props `odontogram_detail` yang dimuat ulang oleh
 * server. Gigi yang ditolak atau belum pasti tidak dikirim lagi sampai halaman dimuat ulang (D-985). Gigi yang kirimannya
 * gagal diingat sampai tersimpan, dan selama itu status simpan tetap gagal; `retry` mengirim ulang semuanya (D-987).
 */
export function usePeriodontalAutosave(
    visitId: number,
    initial: PeriodontalMeasurement[],
    initialVersions: { tooth_number: number; version: number }[],
    queue: SaveQueue,
) {
    const [measurements, setMeasurements] = useState(initial);
    const [lastState, setLastState] =
        useState<Exclude<ProbingSaveState, 'error'>>('idle');
    const [failed, setFailed] = useState<ReadonlySet<number>>(new Set());
    const [blocked, setBlocked] = useState<ReadonlyMap<number, string>>(
        new Map(),
    );
    const latest = useRef(measurements);
    const blockedTeeth = useRef(blocked);
    const failedTeeth = useRef(failed);
    // Versi yang dipegang layar (domains/06-clinical-records/spec.md §4.18): tidak pernah dibaca ulang dari props.
    const versions = useRef(
        new Map(initialVersions.map((row) => [row.tooth_number, row.version])),
    );
    const timer = useRef<number | undefined>(undefined);
    const pendingTooth = useRef<number | null>(null);

    function forget(tooth: number) {
        const next = new Set(failedTeeth.current);

        next.delete(tooth);
        failedTeeth.current = next;
        setFailed(next);
    }

    /** Kiriman gigi ini tidak tersimpan. Gigi yang ditolak atau belum pasti punya pesannya sendiri. */
    function fail(tooth: number) {
        if (blockedTeeth.current.has(tooth)) {
            return;
        }

        failedTeeth.current = new Set(failedTeeth.current).add(tooth);
        setFailed(failedTeeth.current);
        setLastState('idle');
    }

    function block(tooth: number, message: string) {
        forget(tooth);
        blockedTeeth.current = new Map(blockedTeeth.current).set(
            tooth,
            message,
        );
        setBlocked(blockedTeeth.current);
        setLastState('idle');
    }

    /** Terima jawaban sukses; false bila versinya tidak ikut datang, sehingga simpanannya belum pasti. */
    function accept(tooth: number, page: Page): boolean {
        const version = savedVersion(page, {
            kind: 'periodontal',
            visit_id: visitId,
            tooth_number: tooth,
            follow_up_id: null,
        });

        if (version === null) {
            block(tooth, UNCERTAIN_SAVE_TEXT);

            return false;
        }

        versions.current.set(tooth, version);
        forget(tooth);
        setLastState('saved');

        return true;
    }

    /** Berangkat dari antrean: isi dan versi dibaca di sini, bukan saat masuk antrean. */
    function send(tooth: number, done: (succeeded: boolean) => void) {
        if (blockedTeeth.current.has(tooth)) {
            done(false);

            return;
        }

        let succeeded = false;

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
                onStart: () => setLastState('saving'),
                onSuccess: (page) => {
                    succeeded = accept(tooth, page);
                },
                onError: (errors) => {
                    if (errors.base_version) {
                        block(tooth, errors.base_version);
                    } else {
                        fail(tooth);
                    }
                },
                onNetworkError: () => fail(tooth),
                // Jawaban yang bukan halaman Inertia (mis. 502) hanya sampai di sini, tanpa `onError`.
                onFinish: () => {
                    if (!succeeded) {
                        fail(tooth);
                    }

                    done(succeeded);
                },
            },
        );
    }

    function save(tooth: number) {
        // Jeda milik gigi lain tetap berjalan.
        if (pendingTooth.current === tooth) {
            window.clearTimeout(timer.current);
            pendingTooth.current = null;
        }

        if (!blockedTeeth.current.has(tooth)) {
            queue.add(`periodontal:${tooth}`, (done) => send(tooth, done));
        }
    }

    function flush() {
        if (pendingTooth.current !== null) {
            save(pendingTooth.current);
        }
    }

    // Panel dilepas sebelum jeda habis: kirim sekarang, agar pengguna yang sama tidak menolak dirinya sendiri.
    const flushOnUnmount = useRef(flush);

    useEffect(() => {
        flushOnUnmount.current = flush;
    });

    useEffect(() => () => flushOnUnmount.current(), []);

    const saveState: ProbingSaveState =
        lastState !== 'saving' && failed.size > 0 ? 'error' : lastState;

    return {
        measurements,
        saveState,
        blocked,
        retry: () => failedTeeth.current.forEach(save),
        resetSaveState: () => setLastState('idle'),
        flush,
        change: (tooth: number, rows: PeriodontalMeasurement[]) => {
            // Pindah lewat grafik tidak melewati `flush`: gigi sebelumnya dikirim sebelum jedanya diganti gigi ini.
            if (pendingTooth.current !== tooth) {
                flush();
            }

            const next = [
                ...latest.current.filter((row) => row.tooth_number !== tooth),
                ...rows,
            ];

            latest.current = next;
            setMeasurements(next);
            setLastState('idle');
            pendingTooth.current = tooth;
            window.clearTimeout(timer.current);
            timer.current = window.setTimeout(() => save(tooth), AUTOSAVE_MS);
        },
    };
}
