import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { POLLING_INTERVAL_SLOW_MS } from '@/hooks/use-polling';

/** Props yang dimuat ulang tiap putaran (domains/08-assistant-calendar/ui.md §5). */
const RELOAD_ONLY = [
    'calendar',
    'pendingApprovalsReminderCount',
    'needsAttention',
];

// LIVE-06 / 02-architecture.md §Polling: basi bila gagal >= 2 kali berturut-turut atau data lebih tua dari 3x interval.
const STALE_AFTER_FAILURES = 2;
const STALE_AFTER_INTERVALS = 3;

type CalendarReload = {
    lastUpdatedAt: string | null;
    isStale: boolean;
    /** Muat ulang sekarang (mis. setelah panel mengubah data, atau tombol "Muat ulang"); tidak menunggu jeda. */
    refresh: () => void;
};

/**
 * Reload periodik halaman kalender lewat Inertia (domains/08-assistant-calendar/ui.md §5). Bukan `usePolling`: hook itu memuat JSON dari
 * URL dan tidak bisa dijeda untuk reload Inertia. Selama `paused` (panel sedang menyimpan, `onSavingChange`) tidak
 * memulai reload baru; reload yang sedang berjalan dibiarkan selesai. Tidak memuat saat tab tersembunyi. Tidak memindah
 * scroll atau state (domains/08-assistant-calendar/ui.md §5).
 */
export function useCalendarReload({
    paused,
}: {
    paused: boolean;
}): CalendarReload {
    const [lastUpdatedAt, setLastUpdatedAt] = useState<string | null>(() =>
        new Date().toISOString(),
    );
    const [failures, setFailures] = useState(0);
    const [outdated, setOutdated] = useState(false);
    const pausedRef = useRef(paused);
    const runningRef = useRef(false);

    pausedRef.current = paused;

    // Tanpa useCallback: React Compiler memoisasi fungsi ini (05-code-style-react.md §4.1).
    function load(): void {
        let succeeded = false;

        runningRef.current = true;
        router.reload({
            // `router.reload` Inertia v3 selalu mempertahankan scroll dan state (opsinya tidak ada di `ReloadOptions`).
            only: RELOAD_ONLY,
            onSuccess: () => {
                succeeded = true;
                setLastUpdatedAt(new Date().toISOString());
                setFailures(0);
                setOutdated(false);
            },
            onFinish: () => {
                runningRef.current = false;

                if (!succeeded) {
                    setFailures((count) => count + 1);
                }
            },
        });
    }

    useEffect(() => {
        const timer = setInterval(() => {
            if (!pausedRef.current && !runningRef.current && !document.hidden) {
                load();
            }
        }, POLLING_INTERVAL_SLOW_MS);

        return () => clearInterval(timer);
    }, [load]);

    useEffect(() => {
        const timer = setTimeout(
            () => setOutdated(true),
            STALE_AFTER_INTERVALS * POLLING_INTERVAL_SLOW_MS,
        );

        return () => clearTimeout(timer);
    }, [lastUpdatedAt]);

    return {
        lastUpdatedAt,
        isStale: failures >= STALE_AFTER_FAILURES || outdated,
        refresh: load,
    };
}
