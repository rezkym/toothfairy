import { useEffect, useRef, useState } from 'react';

// Interval polling (02-architecture.md §Polling, tabel): antrean/kuota/status 2 dtk, notifikasi 10 dtk.
export const POLLING_INTERVAL_FAST_MS = 2000;
export const POLLING_INTERVAL_SLOW_MS = 10000;

// LIVE-06 / 02-architecture.md §Polling: basi bila gagal >= 2 kali berturut-turut atau data lebih tua dari 3x interval.
const STALE_AFTER_FAILURES = 2;
const STALE_AFTER_INTERVALS = 3;

const STATUS_UNAUTHENTICATED = 401;
const STATUS_SESSION_EXPIRED = 419;
const STATUS_TOO_MANY_REQUESTS = 429;
const MS_PER_SECOND = 1000;

export type PollingResult<T> = {
    data: T | null;
    isStale: boolean;
    lastUpdatedAt: string | null;
    error: Error | null;
    refresh: () => void;
};

type PollingOptions<T> = {
    /** Default true; false = tanpa fetch dan tanpa timer. */
    enabled?: boolean;
    /** Props Inertia: langsung menjadi `data` (tanpa skeleton), versinya menjadi pembanding respons polling. */
    initialData?: T;
};

type PollingState<T> = {
    url: string;
    data: T | null;
    lastUpdatedAt: string | null;
    error: Error | null;
    failures: number;
    sessionEnded: boolean;
    outdated: boolean;
};

type Poller = { refresh: () => void; stop: () => void };

type PollerHandlers = {
    onSuccess: (body: unknown) => void;
    onFailure: (error: Error, sessionEnded: boolean) => void;
};

/**
 * Polling data JSON dengan interval tetap (02-architecture.md §Polling, PRD LIVE-02..06, D-157).
 *
 * - Tidak mengirim request baru selama request sebelumnya berjalan; berhenti saat tab tersembunyi dan fetch sekali
 *   saat terlihat lagi (02-architecture.md §Polling, butir Penjadwalan).
 * - Respons dengan `queue_version` (atau `session.queue_version`) lebih kecil dari data yang tampil diabaikan (LIVE-05).
 * - `isStale` bila gagal >= 2 kali berturut-turut, data > 3x interval, atau sesi berakhir (401/419/redirect gerbang).
 * - `initialData` yang berubah (respons Inertia setelah aksi sendiri, LIVE-04) diadopsi bila versinya tidak lebih lama.
 */
export function usePolling<T>(
    url: string,
    intervalMs: number,
    options: PollingOptions<T> = {},
): PollingResult<T> {
    const { enabled = true, initialData } = options;
    const [state, setState] = useState(() =>
        createInitialState<T>(url, initialData),
    );
    const refreshRef = useRef<() => void>(() => {});
    const initialKey = JSON.stringify(initialData ?? null);
    const seenInitialKey = useRef(initialKey);

    if (state.url !== url) {
        setState(createInitialState<T>(url, initialData));
    }

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const poller = startPoller(url, intervalMs, {
            onSuccess: (body) =>
                setState((previous) =>
                    acceptResponse(previous, body as T, new Date()),
                ),
            onFailure: (error, sessionEnded) =>
                setState((previous) => ({
                    ...previous,
                    error,
                    failures: previous.failures + 1,
                    sessionEnded: previous.sessionEnded || sessionEnded,
                })),
        });

        refreshRef.current = poller.refresh;

        return () => {
            poller.stop();
            refreshRef.current = () => {};
        };
    }, [enabled, url, intervalMs]);

    useEffect(() => {
        if (!enabled || state.lastUpdatedAt === null) {
            return;
        }

        const timer = setTimeout(
            () => setState((previous) => ({ ...previous, outdated: true })),
            STALE_AFTER_INTERVALS * intervalMs,
        );

        return () => clearTimeout(timer);
    }, [enabled, intervalMs, state.lastUpdatedAt]);

    useEffect(() => {
        if (seenInitialKey.current === initialKey) {
            return;
        }

        seenInitialKey.current = initialKey;

        const incoming = JSON.parse(initialKey) as T | null;

        if (incoming !== null) {
            setState((previous) =>
                acceptResponse(previous, incoming, new Date()),
            );
        }
    }, [initialKey]);

    const current = state.url === url ? state : createInitialState<T>(url);

    return {
        data: current.data,
        isStale:
            current.failures >= STALE_AFTER_FAILURES ||
            current.sessionEnded ||
            current.outdated,
        lastUpdatedAt: current.lastUpdatedAt,
        error: current.error,
        refresh: () => refreshRef.current(),
    };
}

function createInitialState<T>(url: string, initialData?: T): PollingState<T> {
    return {
        url,
        data: initialData ?? null,
        lastUpdatedAt:
            initialData === undefined ? null : new Date().toISOString(),
        error: null,
        failures: 0,
        sessionEnded: false,
        outdated: false,
    };
}

// Respons lebih lama diabaikan seluruhnya: bukan sukses, bukan gagal (hitungan gagal tidak berubah).
function acceptResponse<T>(
    previous: PollingState<T>,
    incoming: T,
    receivedAt: Date,
): PollingState<T> {
    if (isOlderVersion(incoming, previous.data)) {
        return previous;
    }

    return {
        ...previous,
        data: incoming,
        lastUpdatedAt: receivedAt.toISOString(),
        error: null,
        failures: 0,
        sessionEnded: false,
        outdated: false,
    };
}

function isOlderVersion(incoming: unknown, current: unknown): boolean {
    const incomingVersion = readVersion(incoming);
    const currentVersion = readVersion(current);

    return (
        incomingVersion !== null &&
        currentVersion !== null &&
        incomingVersion < currentVersion
    );
}

// `queue_version` top-level (summary, status saya) lalu `session.queue_version` (antrean petugas, D-156);
// tanpa keduanya (unread-count) tidak ada pembanding.
function readVersion(data: unknown): number | null {
    return (
        numberField(data, 'queue_version') ??
        numberField(objectField(data, 'session'), 'queue_version')
    );
}

function objectField(value: unknown, key: string): unknown {
    return typeof value === 'object' && value !== null && key in value
        ? (value as Record<string, unknown>)[key]
        : null;
}

function numberField(value: unknown, key: string): number | null {
    const field = objectField(value, key);

    return typeof field === 'number' ? field : null;
}

function startPoller(
    url: string,
    intervalMs: number,
    handlers: PollerHandlers,
): Poller {
    const controller = new AbortController();
    let intervalId: ReturnType<typeof setInterval> | null = null;
    let isRequestRunning = false;
    let isHalted = false;
    let pausedUntil = 0;

    async function load(): Promise<void> {
        if (isRequestRunning) {
            return;
        }

        isRequestRunning = true;

        try {
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                cache: 'no-store',
                // Gerbang 302 (login/password sementara/consent) tidak diikuti: tanpa halaman HTML tiap interval.
                redirect: 'manual',
                signal: controller.signal,
            });

            await handleResponse(response);
        } catch (error) {
            // Abort karena unmount/url berganti disengaja, bukan kegagalan polling.
            if (!controller.signal.aborted) {
                handlers.onFailure(toError(error), false);
            }
        } finally {
            isRequestRunning = false;
        }
    }

    async function handleResponse(response: Response): Promise<void> {
        if (controller.signal.aborted) {
            return;
        }

        if (response.ok) {
            const body: unknown = await response.json();

            if (!controller.signal.aborted) {
                handlers.onSuccess(body);
            }

            return;
        }

        const reason =
            response.type === 'opaqueredirect'
                ? response.type
                : response.status;
        const sessionEnded =
            response.type === 'opaqueredirect' ||
            response.status === STATUS_UNAUTHENTICATED ||
            response.status === STATUS_SESSION_EXPIRED;

        isHalted = sessionEnded;

        if (response.status === STATUS_TOO_MANY_REQUESTS) {
            pausedUntil = Date.now() + retryAfterMs(response);
        }

        handlers.onFailure(
            new Error(`Polling request failed: ${reason}`),
            sessionEnded,
        );
    }

    function tick(): void {
        if (!isHalted && !document.hidden && Date.now() >= pausedUntil) {
            void load();
        }
    }

    function start(): void {
        intervalId ??= setInterval(tick, intervalMs);
    }

    function stopInterval(): void {
        if (intervalId !== null) {
            clearInterval(intervalId);
            intervalId = null;
        }
    }

    function onVisibilityChange(): void {
        if (document.hidden) {
            stopInterval();

            return;
        }

        tick();
        start();
    }

    if (!document.hidden) {
        void load();
        start();
    }

    document.addEventListener('visibilitychange', onVisibilityChange);

    return {
        refresh: () => {
            isHalted = false;
            void load();
        },
        stop: () => {
            stopInterval();
            document.removeEventListener(
                'visibilitychange',
                onVisibilityChange,
            );
            controller.abort();
        },
    };
}

function retryAfterMs(response: Response): number {
    const seconds = Number(response.headers.get('Retry-After'));

    return Number.isFinite(seconds) && seconds > 0
        ? seconds * MS_PER_SECOND
        : 0;
}

function toError(error: unknown): Error {
    return error instanceof Error ? error : new Error(String(error));
}
