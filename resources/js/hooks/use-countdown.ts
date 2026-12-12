import { useEffect, useState } from 'react';

/**
 * Hitung mundur per detik dari `initialSeconds` sampai 0, lalu timer berhenti (D-201 butir f).
 * Dipakai `auth/verify-otp` untuk "Kirim ulang dalam 0:59" dari prop `resendAfterSeconds` (D-199).
 */
export function useCountdown(initialSeconds: number): number {
    const [seconds, setSeconds] = useState(Math.max(0, initialSeconds));
    const running = seconds > 0;

    useEffect(() => {
        if (!running) {
            return;
        }

        const timer = window.setInterval(() => {
            setSeconds((current) => Math.max(0, current - 1));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [running]);

    return seconds;
}

/** Detik → "m:ss" (domains/01-auth-account/ui.md §5, verifikasi OTP: "Kirim ulang dalam 0:59"). */
export function formatCountdown(totalSeconds: number): string {
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;

    return `${minutes}:${String(seconds).padStart(2, '0')}`;
}
