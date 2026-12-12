import { describe, expect, it } from 'vite-plus/test';

import { newerQueueData } from '@/components/queue/queue-options';
import type { QueueSession } from '@/components/queue/queue-options';

// Harapan dari PRD LIVE-04 (setelah aksi sendiri UI memakai respons server, tidak menunggu polling), LIVE-05 (respons
// lama tidak menimpa versi lebih baru), domains/05-queue/backend.md §5 (antrean petugas membandingkan `session.queue_version`) dan
// D-158 butir 3.
const SESSION = { id: 1, queue_version: 8 } as QueueSession;

function data(id: number, version: number, label: string) {
    return { session: { ...SESSION, id, queue_version: version }, label };
}

describe('newerQueueData (LIVE-04/05, D-158)', () => {
    it('belum ada data polling → props', () => {
        const props = data(1, 8, 'props');

        expect(newerQueueData(null, props)).toBe(props);
    });

    it('polling versi lebih baru atau sama → polling', () => {
        const props = data(1, 8, 'props');

        expect(newerQueueData(data(1, 9, 'poll'), props).label).toBe('poll');
        expect(newerQueueData(data(1, 8, 'poll'), props).label).toBe('poll');
    });

    it('props hasil aksi sendiri lebih baru → props', () => {
        expect(
            newerQueueData(data(1, 7, 'poll'), data(1, 8, 'props')).label,
        ).toBe('props');
    });

    it('polling sesi lain (sesi baru saja diganti) → props', () => {
        expect(
            newerQueueData(data(2, 99, 'poll'), data(1, 8, 'props')).label,
        ).toBe('props');
    });
});
