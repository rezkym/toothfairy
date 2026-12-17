import { useState } from 'react';

import { SessionCard } from '@/components/booking/session-card';
import type { SessionCardSession } from '@/components/booking/session-card';
import { withSummary } from '@/components/booking/session-summary';
import type { SessionSummary } from '@/components/booking/session-summary';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import { POLLING_INTERVAL_FAST_MS, usePolling } from '@/hooks/use-polling';
import type { PollingResult } from '@/hooks/use-polling';
import { summary } from '@/routes/polling/sessions';

type LiveSession = SessionCardSession & { queue_version: number };

/** Polling ringkasan sesi tiap 2 dtk (02-architecture.md §Polling); `sessionId` null = tanpa request. */
export function useSessionSummary(
    sessionId: number | null,
): PollingResult<SessionSummary> {
    return usePolling<SessionSummary>(
        summary.url(sessionId ?? 0),
        POLLING_INTERVAL_FAST_MS,
        { enabled: sessionId !== null },
    );
}

/**
 * Kartu sesi jadwal publik ter-poll (domains/03-schedule-sessions/ui.md §2, D-158 butir 2): tiap kartu yang tampil memakai summary-nya sendiri,
 * indikator kesegaran di kaki kartu (kartu publik bukan tombol), tanpa live region. Sebelum respons pertama nilai props
 * tetap tampil. Keterbatasan diterima: limiter bersama 120/menit/IP, jadi > 4 kartu dapat terkena 429 lalu tampil basi.
 */
export function LiveSessionCard({ session }: { session: LiveSession }) {
    const polling = useSessionSummary(session.id);

    return (
        <SessionCard
            session={withSummary(session, polling.data)}
            showDelay
            footer={
                <FreshnessIndicator
                    lastUpdatedAt={polling.lastUpdatedAt}
                    isStale={polling.isStale}
                    timeZone={session.branch_timezone}
                    onRetry={polling.refresh}
                />
            }
        />
    );
}

/**
 * Isi tepat di bawah kartu sesi terpilih booking (domains/04-booking/ui.md §3.1, D-158 butir 5/6): indikator kesegaran (di luar
 * tombol kartu) + live region polite yang mengumumkan "Sisa kuota sekarang N" hanya saat nilainya berubah.
 */
export function SelectedSessionLive({
    remainingCapacity,
    timeZone,
    polling,
}: {
    remainingCapacity: number;
    timeZone: string;
    polling: PollingResult<SessionSummary>;
}) {
    const [previous, setPrevious] = useState(remainingCapacity);
    const [announcement, setAnnouncement] = useState('');

    if (previous !== remainingCapacity) {
        setPrevious(remainingCapacity);
        // Sisa negatif dijepit 0 hanya di tampilan (D-107 butir 3d), sama dengan `remaining-capacity`.
        setAnnouncement(
            `Sisa kuota sekarang ${Math.max(remainingCapacity, 0)}`,
        );
    }

    return (
        <div data-test="selected-session-live">
            <FreshnessIndicator
                lastUpdatedAt={polling.lastUpdatedAt}
                isStale={polling.isStale}
                timeZone={timeZone}
                onRetry={polling.refresh}
            />
            <p
                data-test="selected-session-announcement"
                aria-live="polite"
                className="sr-only"
            >
                {announcement}
            </p>
        </div>
    );
}
