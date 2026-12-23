import { useEffect, useState } from 'react';
import { formatCountdown } from '@/hooks/use-countdown';

const SECOND_MS = 1000;

export type WhatsappSchedule = {
    scheduled_at: string;
    state: 'queued' | 'attempted';
    sender_state: 'connected' | 'disconnected' | 'needs_pairing';
};

export function formatWhatsappSchedule(
    { scheduled_at, state, sender_state }: WhatsappSchedule,
    now: number,
): string {
    if (state === 'attempted') return '—';
    if (sender_state !== 'connected') return 'menunggu WhatsApp tersambung';

    const remainingSeconds = Math.ceil(
        (Date.parse(scheduled_at) - now) / SECOND_MS,
    );
    if (remainingSeconds <= 0) return 'segera dikirim';

    return `dikirim dalam ${formatCountdown(remainingSeconds)}`;
}

/** Waktu server saat diperiksa ditambah selang waktu monotonic di peramban. */
export function useWhatsappQueueClock(checkedAt: string): number {
    const [tick, setTick] = useState({ checkedAt, elapsed: 0 });

    useEffect(() => {
        const loadedAt = performance.now();
        const timer = setInterval(() => {
            setTick({ checkedAt, elapsed: performance.now() - loadedAt });
        }, SECOND_MS);

        return () => clearInterval(timer);
    }, [checkedAt]);

    return (
        Date.parse(checkedAt) +
        (tick.checkedAt === checkedAt ? tick.elapsed : 0)
    );
}
