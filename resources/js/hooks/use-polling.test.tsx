import { act, cleanup, renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    POLLING_INTERVAL_FAST_MS,
    POLLING_INTERVAL_SLOW_MS,
    usePolling,
} from '@/hooks/use-polling';

// Harapan dari 02-architecture.md §Polling (tabel interval, paragraf hook, butir Penjadwalan), PRD LIVE-02/04/05/06,
// kontrak JSON D-155/D-156 (domains/05-queue/backend.md §5), design/04-components/02-cards-alerts-badges.md §9 dan keputusan D-157 (jawaban Orca msg_42ba7a11b9d0). Waktu dipalsukan (fake timers),
// `fetch` diganti stub; tidak ada jaringan.
type Payload = {
    queue_version?: number;
    remaining_capacity?: number;
    session?: { queue_version: number };
    unread_count?: number;
};

const URL_SUMMARY = '/polling/sessions/1/summary';
const START = new Date('2026-11-11T07:32:05.000Z');
const FAST = 2000;

const fetchMock = vi.fn();

type StubResponse = {
    ok: boolean;
    status: number;
    type: string;
    headers: Headers;
    json: () => Promise<unknown>;
};

function reply(
    body: unknown,
    init: {
        status?: number;
        type?: string;
        headers?: Record<string, string>;
    } = {},
): StubResponse {
    const status = init.status ?? 200;
    const type = init.type ?? 'basic';

    return {
        ok: status >= 200 && status < 300 && type !== 'opaqueredirect',
        status,
        type,
        headers: new Headers(init.headers),
        json: () => Promise.resolve(body),
    };
}

function replyNotJson(): StubResponse {
    return {
        ...reply(null),
        json: () => Promise.reject(new SyntaxError('Unexpected token <')),
    };
}

function deferred<T>() {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((done) => {
        resolve = done;
    });

    return { promise, resolve };
}

async function advance(ms: number): Promise<void> {
    await act(async () => {
        await vi.advanceTimersByTimeAsync(ms);
    });
}

function setHidden(hidden: boolean): void {
    Object.defineProperty(document, 'hidden', {
        configurable: true,
        get: () => hidden,
    });
    document.dispatchEvent(new Event('visibilitychange'));
}

function signalOf(callIndex: number): AbortSignal {
    return (fetchMock.mock.calls[callIndex][1] as RequestInit)
        .signal as AbortSignal;
}

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(START);
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
    setHidden(false);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('usePolling — konstanta interval (02-architecture.md §Polling, tabel)', () => {
    it('LIVE-02/03: 2 dtk untuk antrean/kuota/status, 10 dtk untuk notifikasi', () => {
        expect(POLLING_INTERVAL_FAST_MS).toBe(2000);
        expect(POLLING_INTERVAL_SLOW_MS).toBe(10000);
    });
});

describe('usePolling — fetch pertama dan interval', () => {
    it('LIVE-02: fetch langsung saat mount dengan header, credentials, cache, redirect manual, dan signal (D-157 butir 3)', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );

        expect(result.current.data).toBeNull();
        expect(result.current.lastUpdatedAt).toBeNull();
        expect(fetchMock).toHaveBeenCalledTimes(1);

        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];

        expect(url).toBe(URL_SUMMARY);
        expect(init.method).toBe('GET');
        expect(init.headers).toEqual({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        });
        expect(init.credentials).toBe('same-origin');
        expect(init.cache).toBe('no-store');
        expect(init.redirect).toBe('manual');
        expect(init.signal).toBeInstanceOf(AbortSignal);

        await advance(0);

        expect(result.current.data).toEqual({ queue_version: 1 });
        expect(result.current.lastUpdatedAt).toBe(START.toISOString());
        expect(result.current.isStale).toBe(false);
        expect(result.current.error).toBeNull();
    });

    it('LIVE-02: fetch berikutnya tiap interval (2 dtk)', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        renderHook(() => usePolling<Payload>(URL_SUMMARY, FAST));
        await advance(0);
        await advance(FAST - 1);

        expect(fetchMock).toHaveBeenCalledTimes(1);

        await advance(1);

        expect(fetchMock).toHaveBeenCalledTimes(2);

        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(3);
    });

    it('LIVE-03: interval mengikuti argumen (10 dtk)', async () => {
        fetchMock.mockResolvedValue(reply({ unread_count: 0 }));

        renderHook(() =>
            usePolling<Payload>(
                '/polling/notifications/unread-count',
                POLLING_INTERVAL_SLOW_MS,
            ),
        );
        await advance(POLLING_INTERVAL_SLOW_MS - 1);

        expect(fetchMock).toHaveBeenCalledTimes(1);

        await advance(1);

        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('LIVE-05, 02-architecture.md §Polling (Penjadwalan): tidak ada request baru selama request sebelumnya belum selesai', async () => {
        const pending = deferred<StubResponse>();

        fetchMock.mockReturnValueOnce(pending.promise);
        fetchMock.mockResolvedValue(reply({ queue_version: 2 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );

        await advance(FAST * 3);

        expect(fetchMock).toHaveBeenCalledTimes(1);

        pending.resolve(reply({ queue_version: 1 }));
        await advance(0);

        expect(result.current.data).toEqual({ queue_version: 1 });

        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});

describe('usePolling — versi (LIVE-05, D-157 butir 2)', () => {
    it('respons dengan queue_version lebih kecil diabaikan: data dan lastUpdatedAt tetap', async () => {
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 5, remaining_capacity: 3 }),
        );
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 4, remaining_capacity: 9 }),
        );

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);

        const firstUpdate = result.current.lastUpdatedAt;

        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(result.current.data).toEqual({
            queue_version: 5,
            remaining_capacity: 3,
        });
        expect(result.current.lastUpdatedAt).toBe(firstUpdate);
    });

    it('versi sama diterima (nilai lain boleh berubah) dan versi lebih besar diterima', async () => {
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 5, remaining_capacity: 3 }),
        );
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 5, remaining_capacity: 2 }),
        );
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 6, remaining_capacity: 1 }),
        );

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);
        await advance(FAST);

        expect(result.current.data?.remaining_capacity).toBe(2);
        expect(result.current.lastUpdatedAt).toBe(
            new Date(START.getTime() + FAST).toISOString(),
        );

        await advance(FAST);

        expect(result.current.data?.queue_version).toBe(6);
    });

    it('D-156: antrean petugas dibandingkan lewat session.queue_version', async () => {
        fetchMock.mockResolvedValueOnce(
            reply({ session: { queue_version: 8 } }),
        );
        fetchMock.mockResolvedValueOnce(
            reply({ session: { queue_version: 7 } }),
        );
        fetchMock.mockResolvedValueOnce(
            reply({ session: { queue_version: 9 } }),
        );

        const { result } = renderHook(() =>
            usePolling<Payload>('/polling/staff/sessions/1/queue', FAST),
        );
        await advance(0);
        await advance(FAST);

        expect(result.current.data?.session?.queue_version).toBe(8);

        await advance(FAST);

        expect(result.current.data?.session?.queue_version).toBe(9);
    });

    it('D-156: respons tanpa versi (unread-count) selalu diterima', async () => {
        fetchMock.mockResolvedValueOnce(reply({ unread_count: 4 }));
        fetchMock.mockResolvedValueOnce(reply({ unread_count: 0 }));

        const { result } = renderHook(() =>
            usePolling<Payload>('/polling/notifications/unread-count', FAST),
        );
        await advance(0);
        await advance(FAST);

        expect(result.current.data).toEqual({ unread_count: 0 });
    });

    it('respons yang diabaikan tidak mengubah hitungan gagal berturut-turut (bukan sukses, bukan gagal; D-157 butir 2)', async () => {
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        fetchMock.mockResolvedValueOnce(reply({ queue_version: 4 }));
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST, {
                initialData: { queue_version: 5 },
            }),
        );
        await advance(0);

        expect(result.current.isStale).toBe(false);

        await advance(FAST);

        expect(result.current.isStale).toBe(false);

        await advance(FAST);

        expect(result.current.isStale).toBe(true);
    });
});

describe('usePolling — tab tersembunyi (02-architecture.md §Polling, Penjadwalan)', () => {
    it('berhenti saat document.hidden, lalu fetch sekali segera saat terlihat dan interval berlanjut', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        renderHook(() => usePolling<Payload>(URL_SUMMARY, FAST));
        await advance(0);

        setHidden(true);
        await advance(FAST * 3);

        expect(fetchMock).toHaveBeenCalledTimes(1);

        setHidden(false);

        expect(fetchMock).toHaveBeenCalledTimes(2);

        await advance(0);
        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(3);
    });

    it('tab sudah tersembunyi saat mount: tidak fetch sampai terlihat', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));
        setHidden(true);

        renderHook(() => usePolling<Payload>(URL_SUMMARY, FAST));
        await advance(FAST * 3);

        expect(fetchMock).not.toHaveBeenCalled();

        setHidden(false);

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('terlihat lagi saat request masih berjalan: tidak menambah request', async () => {
        fetchMock.mockReturnValue(deferred<StubResponse>().promise);

        renderHook(() => usePolling<Payload>(URL_SUMMARY, FAST));
        setHidden(true);
        setHidden(false);

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});

describe('usePolling — basi dan galat (LIVE-06, 02-architecture.md §Polling)', () => {
    it('isStale setelah gagal 2 kali berturut-turut, bukan 1 kali; error terisi', async () => {
        fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);

        expect(result.current.isStale).toBe(false);
        expect(result.current.error).toBeInstanceOf(Error);

        await advance(FAST);

        expect(result.current.isStale).toBe(true);
        expect(result.current.data).toBeNull();
        expect(result.current.lastUpdatedAt).toBeNull();
    });

    it.each([
        ['status 500', () => reply(null, { status: 500 })],
        ['status 404', () => reply(null, { status: 404 })],
        ['status 403', () => reply(null, { status: 403 })],
        ['badan bukan JSON', () => replyNotJson()],
    ])('D-157 butir 4: %s dihitung gagal', async (_label, make) => {
        fetchMock.mockImplementation(() => Promise.resolve(make()));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);

        expect(result.current.isStale).toBe(false);
        expect(result.current.error).toBeInstanceOf(Error);

        await advance(FAST);

        expect(result.current.isStale).toBe(true);
    });

    it('gagal harus berturut-turut: gagal, sukses, gagal tidak membuat basi', async () => {
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        fetchMock.mockResolvedValueOnce(reply({ queue_version: 1 }));
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);
        await advance(FAST);
        await advance(FAST);

        expect(result.current.isStale).toBe(false);
    });

    it('basi: data lama tetap ada; sukses berikutnya mengembalikan segar dan mengosongkan error', async () => {
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 1, remaining_capacity: 7 }),
        );
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        fetchMock.mockResolvedValueOnce(
            reply({ queue_version: 2, remaining_capacity: 6 }),
        );

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);
        await advance(FAST * 2);

        expect(result.current.isStale).toBe(true);
        expect(result.current.data?.remaining_capacity).toBe(7);
        expect(result.current.error).toBeInstanceOf(Error);

        await advance(FAST);

        expect(result.current.isStale).toBe(false);
        expect(result.current.error).toBeNull();
        expect(result.current.data?.remaining_capacity).toBe(6);
        expect(result.current.lastUpdatedAt).toBe(
            new Date(START.getTime() + FAST * 3).toISOString(),
        );
    });

    it('LIVE-06: data lebih tua dari 3x interval membuat isStale (tepat 3 x interval), dihitung dari lastUpdatedAt', async () => {
        fetchMock.mockResolvedValueOnce(reply({ queue_version: 1 }));
        fetchMock.mockReturnValue(deferred<StubResponse>().promise);

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);
        await advance(FAST * 3 - 1);

        expect(result.current.isStale).toBe(false);

        await advance(1);

        expect(result.current.isStale).toBe(true);
        expect(result.current.data).toEqual({ queue_version: 1 });
        expect(result.current.lastUpdatedAt).toBe(START.toISOString());
    });

    it('umur data direset setiap sukses (tidak basi selama respons terus datang)', async () => {
        fetchMock.mockResolvedValue(reply({ unread_count: 1 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(FAST * 10);

        expect(result.current.isStale).toBe(false);
    });

    it('D-157 butir 5: tab tersembunyi lebih dari 3x interval tetap menandai basi (jujur), segar lagi setelah fetch saat terlihat', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);

        setHidden(true);
        await advance(FAST * 4);

        expect(result.current.isStale).toBe(true);

        await act(async () => {
            setHidden(false);
            await vi.advanceTimersByTimeAsync(0);
        });

        expect(result.current.isStale).toBe(false);
    });
});

describe('usePolling — sesi berakhir dan throttle (D-157 butir 4)', () => {
    it.each([
        ['401', () => reply(null, { status: 401 }), '401'],
        ['419', () => reply(null, { status: 419 }), '419'],
        [
            'redirect gerbang (opaqueredirect)',
            () => reply(null, { status: 0, type: 'opaqueredirect' }),
            'opaqueredirect',
        ],
    ])(
        '%s: langsung basi pada kejadian pertama, polling berhenti, error memuat penyebab',
        async (_label, make, cause) => {
            fetchMock.mockImplementation(() => Promise.resolve(make()));

            const { result } = renderHook(() =>
                usePolling<Payload>(URL_SUMMARY, FAST),
            );
            await advance(0);

            expect(result.current.isStale).toBe(true);
            expect(result.current.error?.message).toContain(cause);

            await advance(FAST * 5);

            expect(fetchMock).toHaveBeenCalledTimes(1);
        },
    );

    it('refresh() setelah sesi berakhir mencoba sekali lagi; bila sukses, segar dan polling berlanjut', async () => {
        fetchMock.mockResolvedValueOnce(reply(null, { status: 401 }));
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);
        await advance(FAST * 3);

        expect(result.current.isStale).toBe(true);

        await act(async () => {
            result.current.refresh();
            await vi.advanceTimersByTimeAsync(0);
        });

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(result.current.isStale).toBe(false);

        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(3);
    });

    it('429 dengan Retry-After: dihitung gagal, tick berikutnya ditunda sampai Retry-After', async () => {
        fetchMock.mockResolvedValueOnce(
            reply(null, { status: 429, headers: { 'Retry-After': '7' } }),
        );
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);

        expect(result.current.error).toBeInstanceOf(Error);
        expect(result.current.isStale).toBe(false);

        await advance(FAST * 3);

        expect(fetchMock).toHaveBeenCalledTimes(1);

        // Tick 8 dtk = tick pertama setelah Retry-After (7 dtk).
        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(result.current.isStale).toBe(false);
    });

    it('429 tanpa Retry-After: tick berikutnya tetap pada interval biasa', async () => {
        fetchMock.mockResolvedValueOnce(reply(null, { status: 429 }));
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        renderHook(() => usePolling<Payload>(URL_SUMMARY, FAST));
        await advance(0);
        await advance(FAST);

        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('429 dua kali berturut-turut membuat basi', async () => {
        fetchMock.mockResolvedValue(
            reply(null, { status: 429, headers: { 'Retry-After': '1' } }),
        );

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(FAST);

        expect(result.current.isStale).toBe(true);
    });
});

describe('usePolling — initialData dan aksi sendiri (LIVE-04, D-157 butir 1)', () => {
    it('initialData langsung menjadi data (tanpa skeleton): lastUpdatedAt = waktu mount, tidak basi, fetch tetap jalan', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 3 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST, {
                initialData: { queue_version: 3, remaining_capacity: 4 },
            }),
        );

        expect(result.current.data).toEqual({
            queue_version: 3,
            remaining_capacity: 4,
        });
        expect(result.current.lastUpdatedAt).toBe(START.toISOString());
        expect(result.current.isStale).toBe(false);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('respons polling dengan versi lebih kecil dari initialData diabaikan', async () => {
        fetchMock.mockResolvedValue(
            reply({ queue_version: 2, remaining_capacity: 9 }),
        );

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST, {
                initialData: { queue_version: 3, remaining_capacity: 4 },
            }),
        );
        await advance(0);

        expect(result.current.data?.remaining_capacity).toBe(4);
    });

    it('initialData berganti (respons Inertia setelah aksi sendiri) dengan versi >= tampil diadopsi dan lastUpdatedAt = sekarang', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 3 }));

        const { result, rerender } = renderHook(
            ({ initialData }: { initialData: Payload }) =>
                usePolling<Payload>(URL_SUMMARY, FAST, { initialData }),
            {
                initialProps: {
                    initialData: { queue_version: 3, remaining_capacity: 4 },
                },
            },
        );
        await advance(0);
        await advance(1000);

        rerender({ initialData: { queue_version: 4, remaining_capacity: 3 } });

        expect(result.current.data).toEqual({
            queue_version: 4,
            remaining_capacity: 3,
        });
        expect(result.current.lastUpdatedAt).toBe(
            new Date(START.getTime() + 1000).toISOString(),
        );
    });

    it('initialData berganti dengan versi lebih kecil dari yang tampil tidak diadopsi', async () => {
        fetchMock.mockResolvedValue(
            reply({ queue_version: 5, remaining_capacity: 1 }),
        );

        const { result, rerender } = renderHook(
            ({ initialData }: { initialData: Payload }) =>
                usePolling<Payload>(URL_SUMMARY, FAST, { initialData }),
            {
                initialProps: {
                    initialData: { queue_version: 3, remaining_capacity: 4 },
                },
            },
        );
        await advance(0);

        rerender({ initialData: { queue_version: 4, remaining_capacity: 8 } });

        expect(result.current.data?.queue_version).toBe(5);
    });

    it('LIVE-05: respons polling lama yang sedang berjalan tidak menimpa data Inertia yang lebih baru', async () => {
        const pending = deferred<StubResponse>();

        fetchMock.mockReturnValueOnce(pending.promise);

        const { result, rerender } = renderHook(
            ({ initialData }: { initialData: Payload }) =>
                usePolling<Payload>(URL_SUMMARY, FAST, { initialData }),
            {
                initialProps: {
                    initialData: { queue_version: 3, remaining_capacity: 4 },
                },
            },
        );

        rerender({ initialData: { queue_version: 4, remaining_capacity: 3 } });
        pending.resolve(reply({ queue_version: 3, remaining_capacity: 4 }));
        await advance(0);

        expect(result.current.data).toEqual({
            queue_version: 4,
            remaining_capacity: 3,
        });
    });
});

describe('usePolling — enabled, url, refresh', () => {
    it('enabled=false: tanpa fetch dan tanpa timer; menjadi true memulai fetch', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result, rerender } = renderHook(
            ({ enabled }: { enabled: boolean }) =>
                usePolling<Payload>(URL_SUMMARY, FAST, { enabled }),
            { initialProps: { enabled: false } },
        );
        await advance(FAST * 3);

        expect(fetchMock).not.toHaveBeenCalled();
        expect(vi.getTimerCount()).toBe(0);
        expect(result.current.data).toBeNull();
        expect(result.current.isStale).toBe(false);

        rerender({ enabled: true });
        await advance(0);

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(result.current.data).toEqual({ queue_version: 1 });
    });

    it('url berganti: state direset, versi lama tidak dipakai pembanding, request lama dibatalkan, fetch langsung ke url baru', async () => {
        fetchMock.mockResolvedValueOnce(reply({ queue_version: 9 }));
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result, rerender } = renderHook(
            ({ url }: { url: string }) => usePolling<Payload>(url, FAST),
            { initialProps: { url: URL_SUMMARY } },
        );
        await advance(0);

        expect(result.current.data?.queue_version).toBe(9);

        const firstSignal = signalOf(0);

        rerender({ url: '/polling/sessions/2/summary' });

        expect(firstSignal.aborted).toBe(true);
        expect(result.current.data).toBeNull();
        expect(result.current.lastUpdatedAt).toBeNull();
        expect(fetchMock).toHaveBeenLastCalledWith(
            '/polling/sessions/2/summary',
            expect.anything(),
        );

        await advance(0);

        expect(result.current.data?.queue_version).toBe(1);
    });

    it('refresh() mengirim fetch sekarang tanpa menunggu interval', async () => {
        fetchMock.mockResolvedValue(reply({ queue_version: 1 }));

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        await advance(0);
        await act(async () => {
            result.current.refresh();
            await vi.advanceTimersByTimeAsync(0);
        });

        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('refresh() adalah no-op selama request masih berjalan', async () => {
        fetchMock.mockReturnValue(deferred<StubResponse>().promise);

        const { result } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );

        act(() => result.current.refresh());

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});

describe('usePolling — pembersihan saat unmount (D-157 butir 5)', () => {
    it('timer dibersihkan, listener visibilitychange dilepas, request berjalan dibatalkan', async () => {
        fetchMock.mockReturnValue(deferred<StubResponse>().promise);

        const { unmount } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );
        const signal = signalOf(0);

        unmount();

        expect(signal.aborted).toBe(true);
        expect(vi.getTimerCount()).toBe(0);

        setHidden(true);
        setHidden(false);
        await advance(FAST * 3);

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('respons yang tiba setelah unmount tidak menimbulkan galat', async () => {
        const pending = deferred<StubResponse>();
        const errors = vi.spyOn(console, 'error').mockImplementation(() => {});

        fetchMock.mockReturnValue(pending.promise);

        const { unmount } = renderHook(() =>
            usePolling<Payload>(URL_SUMMARY, FAST),
        );

        unmount();
        pending.resolve(reply({ queue_version: 1 }));
        await advance(0);

        expect(errors).not.toHaveBeenCalled();

        errors.mockRestore();
    });
});
