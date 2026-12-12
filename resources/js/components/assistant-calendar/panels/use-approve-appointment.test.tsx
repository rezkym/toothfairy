import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { useApproveAppointment } from '@/components/assistant-calendar/panels/use-approve-appointment';

type VisitOptions = {
    preserveScroll?: boolean;
    onStart?: () => void;
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
    onHttpException?: (response: { status: number }) => boolean;
    onNetworkError?: () => boolean;
};

const router = vi.hoisted(() => ({ post: vi.fn() }));
const toast = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router }));
vi.mock('sonner', () => ({ toast }));

// Harapan R2-REVIEW R5: satu perilaku Setujui untuk kotak kalender, panel detail, dan panel daftar sesi (domains/08-assistant-calendar/ui-calendar-grid.md
// §3.5: POST approve tanpa body, galat 422 = toast error pesan server + kalender dimuat ulang; domains/08-assistant-calendar/ui.md §3.8: 403/404 seperti
// `panelVisitOptions`, teks akses hilang domains/08-assistant-calendar/ui.md §4).
afterEach(() => vi.clearAllMocks());

function lastOptions(): VisitOptions {
    return router.post.mock.calls.at(-1)?.[2] as VisitOptions;
}

describe('useApproveAppointment', () => {
    it('POST approve tanpa body + preserveScroll; approvingId selama berjalan; sukses = onDone', () => {
        const onDone = vi.fn();
        const { result } = renderHook(() => useApproveAppointment({ onDone }));

        act(() => result.current.approve(50));
        expect(router.post.mock.calls[0][0]).toBe(
            '/staff/appointments/50/approve',
        );
        expect(router.post.mock.calls[0][1]).toEqual({});
        expect(lastOptions().preserveScroll).toBe(true);

        act(() => lastOptions().onStart?.());
        expect(result.current.approvingId).toBe(50);
        act(() => {
            lastOptions().onSuccess?.();
            lastOptions().onFinish?.();
        });
        expect(onDone).toHaveBeenCalledTimes(1);
        expect(result.current.approvingId).toBeNull();
    });

    it('422 = toast error pesan server (tetap tampil) + onDone', () => {
        const onDone = vi.fn();
        const { result } = renderHook(() => useApproveAppointment({ onDone }));

        act(() => result.current.approve(50));
        act(() => lastOptions().onError?.({ session: 'Sesi sudah ditutup.' }));
        expect(toast.error).toHaveBeenCalledWith('Sesi sudah ditutup.', {
            duration: Infinity,
        });
        expect(onDone).toHaveBeenCalledTimes(1);
    });

    it('403/404 tanpa onAccessLost = toast akses hilang + onDone; dengan onAccessLost = diteruskan', () => {
        const onDone = vi.fn();
        const { result } = renderHook(() => useApproveAppointment({ onDone }));

        act(() => result.current.approve(50));
        expect(lastOptions().onHttpException?.({ status: 403 })).toBe(false);
        expect(toast.error).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
            { duration: Infinity },
        );
        expect(onDone).toHaveBeenCalledTimes(1);

        const onAccessLost = vi.fn();
        const custom = renderHook(() =>
            useApproveAppointment({ onDone, onAccessLost }),
        );
        act(() => custom.result.current.approve(51));
        expect(lastOptions().onHttpException?.({ status: 404 })).toBe(false);
        expect(onAccessLost).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
        );
        expect(onDone).toHaveBeenCalledTimes(1);
    });
});
