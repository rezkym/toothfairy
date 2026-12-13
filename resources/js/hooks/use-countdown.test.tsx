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
    formatCountdown,
    splitSecondsMessage,
    useCountdown,
} from '@/hooks/use-countdown';

// Harapan dari domains/01-auth-account/ui.md §5 (verifikasi OTP, hitung mundur kirim ulang: "Kirim ulang dalam 0:59") dan D-201 butir (f): hitung mundur
// dimulai dari `resendAfterSeconds`, turun tiap detik, berhenti di 0. Waktu dipalsukan (fake timers).
describe('useCountdown', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        cleanup();
        vi.useRealTimers();
    });

    it('mulai dari nilai awal lalu turun satu tiap detik', () => {
        const { result } = renderHook(() => useCountdown(3));

        expect(result.current).toBe(3);

        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(result.current).toBe(2);

        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(result.current).toBe(1);
    });

    it('berhenti di 0 dan tidak menjadi negatif', () => {
        const { result } = renderHook(() => useCountdown(2));

        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(result.current).toBe(0);
        expect(vi.getTimerCount()).toBe(0);
    });

    it('nilai awal 0 langsung 0 tanpa timer', () => {
        const { result } = renderHook(() => useCountdown(0));

        expect(result.current).toBe(0);
        expect(vi.getTimerCount()).toBe(0);
    });

    it('timer dibersihkan saat komponen dilepas', () => {
        const { unmount } = renderHook(() => useCountdown(30));

        unmount();

        expect(vi.getTimerCount()).toBe(0);
    });
});

describe('formatCountdown', () => {
    it.each([
        [59, '0:59'],
        [60, '1:00'],
        [5, '0:05'],
        [0, '0:00'],
        [125, '2:05'],
    ])('%i detik → %s', (seconds, text) => {
        expect(formatCountdown(seconds)).toBe(text);
    });
});

// D-593: peringatan batas per menit menurunkan angka detik dari kalimat server; kalimat tetap satu sumber di lang/id.
describe('splitSecondsMessage', () => {
    it('memecah kalimat server pada deret angka pertama: awal, detik, akhir', () => {
        expect(
            splitSecondsMessage(
                'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 43 detik.',
            ),
        ).toEqual({
            before: 'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam ',
            seconds: 43,
            after: ' detik.',
        });
    });

    it('angka 60 dibaca utuh, bukan per digit', () => {
        expect(
            splitSecondsMessage(
                'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 60 detik.',
            )?.seconds,
        ).toBe(60);
    });

    it('kalimat tanpa angka tidak dipecah (null)', () => {
        expect(splitSecondsMessage('Terlalu banyak percobaan.')).toBeNull();
    });
});
