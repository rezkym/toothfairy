import { act, cleanup, renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { useCalendarReload } from '@/components/assistant-calendar/use-calendar-reload';

const reload = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { reload } }));

// Harapan: domains/08-assistant-calendar/ui.md §5 dan 02-architecture.md §Polling (reload parsial Inertia tiap 10 dtk, `only: ['calendar',
// 'pendingApprovalsReminderCount', 'needsAttention']` (PK-26, D-529), dijeda selama panel menyimpan, reload yang berjalan dibiarkan selesai), domains/08-assistant-calendar/ui.md
// §5 (tidak memindah scroll), LIVE-06 (basi bila gagal ≥2 kali berturut-turut atau data lebih tua dari 3× interval).
const INTERVAL = 10_000;
type ReloadOptions = {
    only: string[];
    onSuccess: () => void;
    onFinish: () => void;
};

const lastOptions = (): ReloadOptions =>
    reload.mock.calls[reload.mock.calls.length - 1][0] as ReloadOptions;

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-11-30T07:00:00Z'));
    reload.mockReset();
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

describe('useCalendarReload', () => {
    // `router.reload` Inertia v3 sudah mempertahankan scroll dan state (`ReloadOptions` tidak memuat kedua opsi itu).
    it('memuat ulang calendar dan pengingat tiap 10 detik lewat reload parsial', () => {
        renderHook(() => useCalendarReload({ paused: false }));

        expect(reload).not.toHaveBeenCalled();

        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });

        expect(reload).toHaveBeenCalledTimes(1);
        expect(lastOptions()).toMatchObject({
            only: [
                'calendar',
                'pendingApprovalsReminderCount',
                'needsAttention',
            ],
        });
    });

    it('selama paused tidak memulai reload baru; setelah dilanjutkan jalan lagi (S3)', () => {
        const { rerender } = renderHook(
            ({ paused }) => useCalendarReload({ paused }),
            { initialProps: { paused: true } },
        );

        act(() => {
            vi.advanceTimersByTime(INTERVAL * 3);
        });
        expect(reload).not.toHaveBeenCalled();

        rerender({ paused: false });
        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });

        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('reload yang sedang berjalan dibiarkan selesai dan tidak diganda', () => {
        renderHook(() => useCalendarReload({ paused: false }));

        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });
        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });

        expect(reload).toHaveBeenCalledTimes(1);

        act(() => lastOptions().onFinish());
        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });

        expect(reload).toHaveBeenCalledTimes(2);
    });

    it('tab tersembunyi: tidak memuat ulang', () => {
        const hidden = vi
            .spyOn(document, 'hidden', 'get')
            .mockReturnValue(true);

        renderHook(() => useCalendarReload({ paused: false }));
        act(() => {
            vi.advanceTimersByTime(INTERVAL * 2);
        });

        expect(reload).not.toHaveBeenCalled();

        hidden.mockRestore();
    });

    it('sukses memperbarui lastUpdatedAt; gagal dua kali berturut-turut membuat basi, sukses memulihkan', () => {
        const { result } = renderHook(() =>
            useCalendarReload({ paused: false }),
        );
        const mountedAt = result.current.lastUpdatedAt;

        expect(mountedAt).toBe('2026-11-30T07:00:00.000Z');
        expect(result.current.isStale).toBe(false);

        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });
        act(() => lastOptions().onFinish());
        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });
        act(() => lastOptions().onFinish());

        expect(result.current.isStale).toBe(true);

        act(() => {
            vi.advanceTimersByTime(INTERVAL);
        });
        act(() => {
            lastOptions().onSuccess();
            lastOptions().onFinish();
        });

        expect(result.current.isStale).toBe(false);
        expect(result.current.lastUpdatedAt).toBe('2026-11-30T07:00:30.000Z');
    });

    it('refresh() memuat ulang segera (mis. setelah panel mengubah data), walau sedang dijeda', () => {
        const { result } = renderHook(() =>
            useCalendarReload({ paused: true }),
        );

        act(() => result.current.refresh());

        expect(reload).toHaveBeenCalledTimes(1);
    });
});
