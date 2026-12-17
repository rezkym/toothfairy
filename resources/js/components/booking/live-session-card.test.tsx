import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    LiveSessionCard,
    SelectedSessionLive,
} from '@/components/booking/live-session-card';
import type { SessionSummary } from '@/components/booking/session-summary';
import type { PollingResult } from '@/hooks/use-polling';

// Harapan dari domains/04-booking/ui.md §3.1 (sisa kuota kartu terpilih ter-poll 2 dtk + indikator kesegaran), §9 (perubahan sisa kuota
// diumumkan hanya untuk sesi terpilih lewat `aria-live="polite"`, "Sisa kuota sekarang 2"), domains/03-schedule-sessions/ui.md §2 (jadwal publik
// "sisa kuota ter-poll"), design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis dan D-158 butir 2/5/6: kartu publik di-poll per kartu tanpa live region.
const SESSION = {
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
    capacity: 5,
    remaining_capacity: 1,
    current_queue_number: null,
    server_time: '2036-11-09T01:00:00.000000Z',
    delay_minutes: null,
};

const mocks = vi.hoisted(() => ({
    calls: [] as [string, number][],
    result: null as unknown,
}));

vi.mock('@/hooks/use-polling', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    usePolling: (url: string, interval: number) => {
        mocks.calls.push([url, interval]);

        return mocks.result;
    },
}));

function polling(
    overrides: Partial<PollingResult<SessionSummary>> = {},
): PollingResult<SessionSummary> {
    return {
        data: SUMMARY,
        isStale: false,
        lastUpdatedAt: '2036-11-09T01:00:05.000Z',
        error: null,
        refresh: vi.fn(),
        ...overrides,
    };
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

afterEach(() => {
    cleanup();
    mocks.calls = [];
});

describe('LiveSessionCard — kartu publik (domains/03-schedule-sessions/ui.md §2, D-158 butir 2)', () => {
    it('memanggil summary sesi itu tiap 2 dtk; sisa kuota dari polling; indikator di dalam kartu; tanpa live region', () => {
        mocks.result = polling();
        render(<LiveSessionCard session={SESSION} />);

        expect(mocks.calls[0]).toEqual(['/polling/sessions/7/summary', 2000]);

        const card = byTest('session-card-7');

        expect(card.textContent).toContain('1 dari 5');
        expect(card.textContent).toContain('Tinggal 1');
        expect(
            card
                .querySelector('[data-test="freshness-indicator"]')
                ?.getAttribute('data-state'),
        ).toBe('fresh');
        expect(card.querySelector('[aria-live]')).toBeNull();
        expect(card.querySelector('button')).toBeNull();
    });

    it('sebelum respons pertama: nilai props tetap tampil (tanpa skeleton angka), indikator memuat', () => {
        mocks.result = polling({ data: null, lastUpdatedAt: null });
        render(<LiveSessionCard session={SESSION} />);

        expect(byTest('session-card-7').textContent).toContain('3 dari 5');
        expect(byTest('freshness-indicator').getAttribute('data-state')).toBe(
            'loading',
        );
    });

    it('penuh dari polling → badge "Penuh" (rumus domains/03-schedule-sessions/backend.md §5)', () => {
        mocks.result = polling({
            data: { ...SUMMARY, remaining_capacity: 0 },
        });
        render(<LiveSessionCard session={SESSION} />);

        expect(byTest('session-card-7').textContent).toContain('Penuh');
    });
});

describe('LiveSessionCard — jadwal mundur (domains/05-queue/ui.md §4, D-716)', () => {
    const SENTENCE =
        'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.';

    it('kalimat baku tampil dari delay_minutes polling, tanpa live region baru', () => {
        mocks.result = polling({ data: { ...SUMMARY, delay_minutes: 40 } });
        render(<LiveSessionCard session={SESSION} />);

        expect(byTest('session-card-delay-7').textContent).toBe(SENTENCE);
        expect(
            byTest('session-card-7').querySelector('[aria-live]'),
        ).toBeNull();
    });

    it('kalimat dari props dipakai sebelum respons pertama, dan hilang saat polling terbaru mengirim null', () => {
        mocks.result = polling({ data: null, lastUpdatedAt: null });

        const view = render(
            <LiveSessionCard session={{ ...SESSION, delay_minutes: 40 }} />,
        );

        expect(byTest('session-card-delay-7').textContent).toBe(SENTENCE);

        mocks.result = polling({ data: { ...SUMMARY, delay_minutes: null } });
        view.rerender(
            <LiveSessionCard session={{ ...SESSION, delay_minutes: 40 }} />,
        );

        expect(
            document.querySelector('[data-test="session-card-delay-7"]'),
        ).toBeNull();
    });

    it('tanpa jadwal mundur tidak ada kalimat', () => {
        mocks.result = polling();
        render(<LiveSessionCard session={SESSION} />);

        expect(
            document.querySelector('[data-test="session-card-delay-7"]'),
        ).toBeNull();
    });
});

describe('SelectedSessionLive — kartu terpilih booking (domains/04-booking/ui.md §3.1)', () => {
    it('indikator kesegaran + live region polite yang kosong saat pertama tampil', () => {
        render(
            <SelectedSessionLive
                remainingCapacity={3}
                timeZone="Asia/Jakarta"
                polling={polling()}
            />,
        );

        const announcement = byTest('selected-session-announcement');

        expect(byTest('selected-session-live').contains(announcement)).toBe(
            true,
        );
        expect(announcement.getAttribute('aria-live')).toBe('polite');
        expect(announcement.className).toContain('sr-only');
        expect(announcement.textContent).toBe('');
        expect(byTest('freshness-indicator').getAttribute('data-state')).toBe(
            'fresh',
        );
    });

    it('sisa kuota berubah → "Sisa kuota sekarang N"; nilai negatif diumumkan 0 (D-107 butir 3d)', () => {
        const view = render(
            <SelectedSessionLive
                remainingCapacity={3}
                timeZone="Asia/Jakarta"
                polling={polling()}
            />,
        );

        view.rerender(
            <SelectedSessionLive
                remainingCapacity={2}
                timeZone="Asia/Jakarta"
                polling={polling()}
            />,
        );
        expect(byTest('selected-session-announcement').textContent).toBe(
            'Sisa kuota sekarang 2',
        );

        view.rerender(
            <SelectedSessionLive
                remainingCapacity={-1}
                timeZone="Asia/Jakarta"
                polling={polling()}
            />,
        );
        expect(byTest('selected-session-announcement').textContent).toBe(
            'Sisa kuota sekarang 0',
        );
    });
});
