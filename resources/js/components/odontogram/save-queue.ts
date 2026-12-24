import { useRef, useState } from 'react';

import { reloadVisitPage } from '@/lib/clinical-version';

/**
 * Satu kiriman antrean. `waited` = berangkat sesudah menunggu kiriman lain; `done` wajib dipanggil saat permintaannya
 * selesai, apa pun hasilnya, dengan `false` bila isinya tidak tersimpan.
 */
export type QueuedSave = (
    done: (succeeded: boolean) => void,
    waited: boolean,
) => void;

export type SaveQueue = ReturnType<typeof createSaveQueue>;

/**
 * Antrean simpan satu panel (D-984): satu permintaan berjalan, berikutnya berangkat sesudah yang pertama selesai. Isi dan
 * versi dibaca kiriman saat berangkat; kiriman menunggu dengan kunci sama digantikan yang terbaru di urutan semula.
 * Antrean hidup di luar siklus efek, jadi tetap berjalan bila panel dilepas.
 */
export function createSaveQueue() {
    const waiting = new Map<string, { send: QueuedSave; waited: boolean }>();
    let isRunning = false;
    let failures = 0;
    let onIdle: (() => void) | null = null;

    function next() {
        const [entry] = waiting;

        if (entry === undefined) {
            isRunning = false;
            onIdle?.();
            onIdle = null;

            return;
        }

        const [key, { send, waited }] = entry;
        waiting.delete(key);
        isRunning = true;
        send((succeeded) => {
            failures += succeeded ? 0 : 1;
            next();
        }, waited);
    }

    return {
        add(key: string, send: QueuedSave) {
            waiting.set(key, { send, waited: isRunning });

            if (!isRunning) {
                next();
            }
        },
        /** Jalankan `run` sesudah antrean kosong; `hadFailure` = ada kiriman gagal sejak dipanggil. */
        whenIdle(run: (hadFailure: boolean) => void) {
            const before = failures;
            const finish = () => run(failures > before);

            if (isRunning) {
                onIdle = finish;
            } else {
                finish();
            }
        },
    };
}

export function useSaveQueue(): SaveQueue {
    const [queue] = useState(createSaveQueue);

    return queue;
}

/**
 * "Muat ulang" di panel (D-985): simpanan tertunda dikirim dulu. Bila ada yang gagal, muat ulang dibatalkan sekali agar
 * pesannya terbaca; klik berikutnya selalu memuat ulang. `canCancel` memberi tahu `flush` apakah klik ini masih bisa
 * dibatalkan.
 */
export function useReloadAfterSaves(
    queue: SaveQueue,
    flush: (canCancel: boolean) => void,
) {
    const wasCancelled = useRef(false);

    return () => {
        flush(!wasCancelled.current);
        queue.whenIdle((hadFailure) => {
            if (hadFailure && !wasCancelled.current) {
                wasCancelled.current = true;

                return;
            }

            reloadVisitPage();
        });
    };
}
