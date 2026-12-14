import { useEffect, useState } from 'react';

/**
 * Hitung mundur per detik dari `initialSeconds` sampai 0, lalu timer berhenti (D-201 butir f).
 * Dipakai `auth/verify-otp` untuk "Kirim ulang dalam 0:59" dari prop `resendAfterSeconds` (D-199), serta peringatan batas per menit di `auth/verify-otp` dan `auth/reset-password` (D-593).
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

/** Kalimat peringatan dari server terpecah di sekitar angka detiknya (D-593). */
export type SecondsMessage = {
    before: string;
    seconds: number;
    after: string;
};

/**
 * Memecah kalimat server ("... Coba lagi dalam 43 detik.") pada deret angka pertama: bagian sebelum, angka detik awal, dan sisa kalimat.
 * Angka awal tetap dari server; halaman menurunkannya dengan `useCountdown` dan menyusun kalimat yang sama (D-593). Tanpa angka → null.
 */
export function splitSecondsMessage(message: string): SecondsMessage | null {
    const match = /^(\D*)(\d+)([\s\S]*)$/.exec(message);

    return match
        ? { before: match[1], seconds: Number(match[2]), after: match[3] }
        : null;
}
