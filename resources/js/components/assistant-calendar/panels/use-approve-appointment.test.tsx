import {
    act,
    cleanup,
    fireEvent,
    render,
    renderHook,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { useApproveAppointment } from '@/components/assistant-calendar/panels/use-approve-appointment';
import { resetRecipientsHook } from '@/test-support/whatsapp/whatsapp-test-fixtures';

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
vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Harapan R2-REVIEW R5: satu perilaku Setujui untuk kotak kalender, panel detail, dan panel daftar sesi (domains/08-assistant-calendar/ui-calendar-grid.md
// §3.5: POST approve tanpa body, galat 422 = toast error pesan server + kalender dimuat ulang; domains/08-assistant-calendar/ui.md §3.8: 403/404 seperti
// `panelVisitOptions`, teks akses hilang domains/08-assistant-calendar/ui.md §4).
afterEach(() => {
    cleanup();
    resetRecipientsHook();
    vi.clearAllMocks();
});

function lastOptions(): VisitOptions {
    return router.post.mock.calls.at(-1)?.[2] as VisitOptions;
}

const SEND = { whatsapp_send: true };

describe('useApproveAppointment', () => {
    it('POST approve tanpa body + preserveScroll; approvingId selama berjalan; sukses = onDone', () => {
        const onDone = vi.fn();
        const { result } = renderHook(() => useApproveAppointment({ onDone }));

        act(() => result.current.approve(50, SEND));
        expect(router.post.mock.calls[0][0]).toBe(
            '/staff/appointments/50/approve',
        );
        // D-856: body = field pilihan Kirim dari dialog setujui (D-847).
        expect(router.post.mock.calls[0][1]).toEqual(SEND);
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

        act(() => result.current.approve(50, SEND));
        act(() => lastOptions().onError?.({ session: 'Sesi sudah ditutup.' }));
        expect(toast.error).toHaveBeenCalledWith('Sesi sudah ditutup.', {
            duration: Infinity,
        });
        expect(onDone).toHaveBeenCalledTimes(1);
    });

    it('403/404 tanpa onAccessLost = toast akses hilang + onDone; dengan onAccessLost = diteruskan', () => {
        const onDone = vi.fn();
        const { result } = renderHook(() => useApproveAppointment({ onDone }));

        act(() => result.current.approve(50, SEND));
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
        act(() => custom.result.current.approve(51, SEND));
        expect(lastOptions().onHttpException?.({ status: 404 })).toBe(false);
        expect(onAccessLost).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
        );
        expect(onDone).toHaveBeenCalledTimes(1);
    });
});

// Sumber: spec tukang 3b §3.3 (Setujui satu pendaftaran lewat dialog Kirim WhatsApp; polling kalender dijeda selama dialog terbuka atau
// menyimpan), jawaban mandor P3 (galat `whatsapp_*` di dalam dialog, galat lain tetap toast + muat ulang), D-847.
describe('useApproveAppointment — dialog setujui (D-847)', () => {
    function Harness({
        onDone,
        onDialogOpenChange,
    }: {
        onDone: () => void;
        onDialogOpenChange: (open: boolean) => void;
    }) {
        const approval = useApproveAppointment({ onDone, onDialogOpenChange });

        return (
            <>
                <button
                    type="button"
                    onClick={(event) =>
                        approval.request(
                            { id: 50, patientName: 'Wati Lestari' },
                            event.currentTarget,
                        )
                    }
                >
                    Buka
                </button>
                {approval.dialog}
            </>
        );
    }

    function openDialog() {
        const onDone = vi.fn();
        const onDialogOpenChange = vi.fn();
        render(
            <Harness onDone={onDone} onDialogOpenChange={onDialogOpenChange} />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Buka' }));

        return { onDone, onDialogOpenChange };
    }

    it('meminta setujui membuka dialog bernama pasien tanpa mengirim; polling dijeda', () => {
        const { onDialogOpenChange } = openDialog();

        expect(
            screen.getByRole('heading', {
                name: 'Setujui pendaftaran Wati Lestari?',
            }),
        ).not.toBeNull();
        expect(router.post).not.toHaveBeenCalled();
        expect(onDialogOpenChange).toHaveBeenLastCalledWith(true);
    });

    it('"Setujui" di dialog mengirim field pilihan; sukses menutup dialog dan memanggil onDone', () => {
        const { onDone, onDialogOpenChange } = openDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));

        expect(router.post.mock.calls[0][0]).toBe(
            '/staff/appointments/50/approve',
        );
        expect(router.post.mock.calls[0][1]).toEqual({
            whatsapp_send: true,
        });

        act(() => {
            lastOptions().onStart?.();
            lastOptions().onSuccess?.();
            lastOptions().onFinish?.();
        });

        expect(onDone).toHaveBeenCalledTimes(1);
        expect(screen.queryByRole('dialog')).toBeNull();
        expect(onDialogOpenChange).toHaveBeenLastCalledWith(false);
    });

    it('galat 422 `whatsapp_*`: alert danger di dalam dialog, dialog tetap terbuka, tanpa toast', () => {
        const { onDone } = openDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        act(() =>
            lastOptions().onError?.({
                whatsapp_recipient:
                    'Pilih penerima pesan WhatsApp untuk Wati Lestari.',
            }),
        );

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            document.querySelector('[data-test="whatsapp-send-error"]')
                ?.textContent,
        ).toBe('Pilih penerima pesan WhatsApp untuk Wati Lestari.');
        expect(toast.error).not.toHaveBeenCalled();
        expect(onDone).not.toHaveBeenCalled();
    });

    it('galat 422 lain: dialog menutup, toast error tetap tampil + onDone (perilaku lama)', () => {
        const { onDone } = openDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        act(() => lastOptions().onError?.({ session: 'Sesi sudah ditutup.' }));

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(toast.error).toHaveBeenCalledWith('Sesi sudah ditutup.', {
            duration: Infinity,
        });
        expect(onDone).toHaveBeenCalledTimes(1);
    });
});
