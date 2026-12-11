import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { TemporaryAccountNotice } from '@/components/patients/temporary-account-notice';

const mocks = vi.hoisted(() => ({
    listeners: new Map<string, (event: CustomEvent) => void>(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, callback: (event: CustomEvent) => void) => {
            mocks.listeners.set(name, callback);

            return () => mocks.listeners.delete(name);
        },
    },
}));

const MESSAGE = 'Minta pasien login dan mengganti password sekarang di klinik.';

function sendFlash(flash: Record<string, unknown>): void {
    act(() => {
        mocks.listeners.get('flash')?.(
            new CustomEvent('inertia:flash', { detail: { flash } }),
        );
    });
}

beforeEach(() => {
    mocks.listeners.clear();
});

afterEach(() => {
    cleanup();
});

// Harapan dari 04-security-privacy.md §Sandi awal bersama (pesan wajib setelah akun sementara dibuat), D-145 butir 9 (flash terpisah
// `temporaryAccountMessage`, bukan digabung ke toast) dan butir tambahan D-145 AUTH19-B (jawaban orchestrator
// `msg_8ea91d4289f6`): alert warning di atas halaman, teks server persis, tombol "Tutup", tidak hilang otomatis.
describe('TemporaryAccountNotice (04-security-privacy.md §Sandi awal bersama, D-145 AUTH19-B)', () => {
    it('tidak menampilkan apa pun sebelum ada flash temporaryAccountMessage', () => {
        render(<TemporaryAccountNotice />);

        expect(
            document.querySelector('[data-test="temporary-account-message"]'),
        ).toBeNull();

        sendFlash({
            toast: { type: 'success', message: 'Pasien dipindahkan.' },
        });

        expect(
            document.querySelector('[data-test="temporary-account-message"]'),
        ).toBeNull();
    });

    it('flash temporaryAccountMessage tampil sebagai alert warning dengan teks server persis dan tombol "Tutup"', () => {
        render(<TemporaryAccountNotice />);
        sendFlash({ temporaryAccountMessage: MESSAGE });

        const alert = document.querySelector(
            '[data-test="temporary-account-message"]',
        ) as HTMLElement;
        expect(alert).not.toBeNull();
        expect(alert.getAttribute('data-slot')).toBe('alert');
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.textContent).toContain(MESSAGE);
        expect(screen.getByRole('button', { name: 'Tutup' })).not.toBeNull();
    });

    it('"Tutup" menghilangkan pesan; flash berikutnya menampilkannya lagi', () => {
        render(<TemporaryAccountNotice />);
        sendFlash({ temporaryAccountMessage: MESSAGE });

        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));
        expect(
            document.querySelector('[data-test="temporary-account-message"]'),
        ).toBeNull();

        sendFlash({ temporaryAccountMessage: MESSAGE });
        expect(
            document.querySelector('[data-test="temporary-account-message"]'),
        ).not.toBeNull();
    });

    it('pesan wajib tidak hilang sendiri (tanpa batas waktu) dan tidak hilang oleh flash lain', () => {
        vi.useFakeTimers();

        try {
            render(<TemporaryAccountNotice />);
            sendFlash({ temporaryAccountMessage: MESSAGE });

            act(() => {
                vi.advanceTimersByTime(10 * 60 * 1000);
            });
            sendFlash({ toast: { type: 'success', message: 'Lain.' } });

            expect(
                document.querySelector(
                    '[data-test="temporary-account-message"]',
                ),
            ).not.toBeNull();
        } finally {
            vi.useRealTimers();
        }
    });

    it('berhenti mendengarkan flash setelah dilepas', () => {
        const { unmount } = render(<TemporaryAccountNotice />);

        unmount();

        expect(mocks.listeners.has('flash')).toBe(false);
    });
});
