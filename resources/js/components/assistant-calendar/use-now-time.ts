import { useEffect, useState } from 'react';
import { formatTime } from '@/lib/format-date';

const MINUTE_MS = 60_000;

export type NowTime = {
    /** Jam `HH.mm` di zona sumbu (bubble garis waktu). */
    label: string;
    /** Menit sejak 00.00 di zona sumbu. */
    minute: number;
};

/** Jam sekarang di zona sumbu, diperbarui per menit di sisi klien (domains/08-assistant-calendar/ui.md §2.6). */
export function useNowTime(timeZone: string): NowTime {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), MINUTE_MS);

        return () => clearInterval(timer);
    }, []);

    const label = formatTime(now.toISOString(), timeZone);
    const [hour, minute] = label.split('.').map(Number);

    return { label, minute: hour * 60 + minute };
}
