import { cleanup, renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { useFlashToast } from '@/hooks/use-flash-toast';

const mocks = vi.hoisted(() => ({
    listeners: new Map<string, (event: CustomEvent) => void>(),
    toast: {
        success: vi.fn(),
        info: vi.fn(),
        warning: vi.fn(),
        error: vi.fn(),
    },
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, callback: (event: CustomEvent) => void) => {
            mocks.listeners.set(name, callback);

            return () => mocks.listeners.delete(name);
        },
    },
}));

vi.mock('sonner', () => ({ toast: mocks.toast }));

function sendFlash(flash: Record<string, unknown>): void {
    mocks.listeners.get('flash')?.(
        new CustomEvent('inertia:flash', { detail: { flash } }),
    );
}

beforeEach(() => {
    vi.clearAllMocks();
});

afterEach(() => {
    cleanup();
});

describe('useFlashToast (DL-48, design/04-components/05-overlays-feedback.md §7)', () => {
    it.each([
        ['success', 4000],
        ['info', 5000],
        ['warning', 6000],
    ] as const)(
        'flash $0 memanggil toast.$0 dengan pesan, deskripsi, dan durasi $1 ms',
        (type, duration) => {
            renderHook(() => useFlashToast());

            sendFlash({
                toast: {
                    type,
                    message: 'Pendaftaran disetujui.',
                    description: 'Nomor antrean 7 untuk Siti Aminah.',
                },
            });

            expect(mocks.toast[type]).toHaveBeenCalledWith(
                'Pendaftaran disetujui.',
                {
                    description: 'Nomor antrean 7 untuk Siti Aminah.',
                    duration,
                },
            );
        },
    );

    it('flash error tidak hilang otomatis (durasi tak terbatas)', () => {
        renderHook(() => useFlashToast());

        sendFlash({
            toast: {
                type: 'error',
                message: 'Gagal menyimpan. Periksa koneksi lalu coba lagi.',
            },
        });

        expect(mocks.toast.error).toHaveBeenCalledWith(
            'Gagal menyimpan. Periksa koneksi lalu coba lagi.',
            { description: undefined, duration: Infinity },
        );
    });

    it('tidak menampilkan toast bila flash tidak berisi toast', () => {
        renderHook(() => useFlashToast());

        sendFlash({ other: 'x' });

        for (const fn of Object.values(mocks.toast)) {
            expect(fn).not.toHaveBeenCalled();
        }
    });

    it('berhenti mendengarkan flash setelah dilepas', () => {
        const { unmount } = renderHook(() => useFlashToast());

        unmount();

        expect(mocks.listeners.has('flash')).toBe(false);
    });
});
