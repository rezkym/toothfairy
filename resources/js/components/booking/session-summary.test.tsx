import { describe, expect, it } from 'vite-plus/test';

import type { SessionCardSession } from '@/components/booking/session-card';
import { withSummary } from '@/components/booking/session-summary';
import type { SessionSummary } from '@/components/booking/session-summary';

// Harapan dari domains/03-schedule-sessions/backend.md §5 (rumus `is_full = remaining_capacity <= 0`, `can_book = state Open && !is_finished
// && remaining_capacity > 0`, sisa negatif tidak dijepit), domains/05-queue/backend.md §5 (tujuh field summary), PRD LIVE-04/LIVE-05 (respons lama
// tidak menimpa data versi lebih baru) dan D-158 butir 3.
const SESSION: SessionCardSession & { queue_version: number } = {
    id: 7,
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2036-11-10T01:00:00.000000Z',
    ends_at: '2036-11-10T05:00:00.000000Z',
    capacity: 5,
    remaining_capacity: 3,
    is_full: false,
    state: 'open',
    state_label: 'Dibuka',
    is_running: false,
    is_finished: false,
    can_book: true,
    queue_version: 4,
};
const SUMMARY: SessionSummary = {
    session_id: 7,
    queue_version: 5,
    capacity: 6,
    remaining_capacity: 2,
    current_queue_number: null,
    server_time: '2036-11-09T01:00:00.000000Z',
    delay_minutes: null,
};

describe('withSummary (domains/03-schedule-sessions/backend.md §5, domains/05-queue/backend.md §5, D-158 butir 3)', () => {
    it('tanpa summary → sesi props apa adanya', () => {
        expect(withSummary(SESSION, null)).toBe(SESSION);
    });

    it('summary sesi lain → sesi props apa adanya', () => {
        expect(withSummary(SESSION, { ...SUMMARY, session_id: 8 })).toBe(
            SESSION,
        );
    });

    it('LIVE-05: summary versi lebih lama dari props (aksi sendiri sudah tampil, LIVE-04) → diabaikan', () => {
        expect(withSummary(SESSION, { ...SUMMARY, queue_version: 3 })).toBe(
            SESSION,
        );
    });

    it('versi sama atau lebih baru → kapasitas + sisa dari summary, is_full/can_book diturunkan dengan rumus server', () => {
        expect(withSummary(SESSION, SUMMARY)).toEqual({
            ...SESSION,
            capacity: 6,
            remaining_capacity: 2,
            is_full: false,
            can_book: true,
            delay_minutes: null,
        });
        expect(
            withSummary(SESSION, { ...SUMMARY, queue_version: 4 }),
        ).toMatchObject({ remaining_capacity: 2 });
    });

    it('BOOK-04: sisa 0 atau negatif (tanpa jepit) → penuh dan tidak bisa dipilih', () => {
        expect(
            withSummary(SESSION, { ...SUMMARY, remaining_capacity: 0 }),
        ).toMatchObject({
            remaining_capacity: 0,
            is_full: true,
            can_book: false,
        });
        expect(
            withSummary(SESSION, { ...SUMMARY, remaining_capacity: -1 }),
        ).toMatchObject({
            remaining_capacity: -1,
            is_full: true,
            can_book: false,
        });
    });

    it('kuota kembali tersedia (pembatalan) → bisa dipilih lagi bila sesi Open dan belum selesai', () => {
        const full = {
            ...SESSION,
            remaining_capacity: 0,
            is_full: true,
            can_book: false,
        };

        expect(withSummary(full, SUMMARY)).toMatchObject({
            is_full: false,
            can_book: true,
        });
        expect(
            withSummary({ ...full, state: 'closed' }, SUMMARY),
        ).toMatchObject({ can_book: false });
        expect(
            withSummary({ ...full, is_finished: true }, SUMMARY),
        ).toMatchObject({ can_book: false });
    });

    it('domains/05-queue/ui.md §4, D-716: delay_minutes dari summary terbaru dibawa ke sesi, termasuk menghapusnya (null)', () => {
        const delayed = withSummary(SESSION, { ...SUMMARY, delay_minutes: 40 });

        expect(delayed.delay_minutes).toBe(40);
        expect(
            withSummary(delayed, {
                ...SUMMARY,
                queue_version: 6,
                delay_minutes: null,
            }).delay_minutes,
        ).toBeNull();
    });

    it('summary lebih lama dari props tidak mengubah delay_minutes', () => {
        const session = { ...SESSION, delay_minutes: 40 };

        expect(
            withSummary(session, {
                ...SUMMARY,
                queue_version: 3,
                delay_minutes: null,
            }),
        ).toBe(session);
    });
});
