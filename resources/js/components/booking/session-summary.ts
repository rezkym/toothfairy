import type { SessionCardSession } from '@/components/booking/session-card';

/** Respons `polling.sessions.summary` (domains/05-queue/backend.md §5, D-155): tujuh field datar. */
export type SessionSummary = {
    session_id: number;
    queue_version: number;
    capacity: number;
    remaining_capacity: number;
    current_queue_number: number | null;
    server_time: string;
    /** Menit jadwal mundur aktif, `null` bila tidak ada; tanpa alasan dan pelaku [D-524]. */
    delay_minutes: number | null;
};

/**
 * Sesi props + sisa kuota hasil polling [D-158 butir 3]. Summary sesi lain atau versi lebih lama dari props (aksi sendiri
 * sudah tampil, LIVE-04/05) diabaikan. `is_full`/`can_book` diturunkan dengan rumus server domains/03-schedule-sessions/backend.md §5 agar kartu dan tombol
 * Daftar mengikuti; server tetap memutuskan saat kirim (422).
 */
export function withSummary<
    T extends SessionCardSession & { queue_version: number },
>(session: T, summary: SessionSummary | null): T {
    if (
        summary === null ||
        summary.session_id !== session.id ||
        summary.queue_version < session.queue_version
    ) {
        return session;
    }

    const remaining = summary.remaining_capacity;

    return {
        ...session,
        capacity: summary.capacity,
        remaining_capacity: remaining,
        delay_minutes: summary.delay_minutes,
        is_full: remaining <= 0,
        can_book:
            session.state === 'open' && !session.is_finished && remaining > 0,
    };
}
