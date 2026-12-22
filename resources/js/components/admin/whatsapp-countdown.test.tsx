import { act, renderHook } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import {
    formatWhatsappSchedule,
    useWhatsappQueueClock,
} from '@/components/admin/whatsapp-countdown';

const CHECKED_AT = '2036-11-10T10:00:00Z';
const BASE_TIME = Date.parse(CHECKED_AT);
const ROW = {
    scheduled_at: '2036-11-10T10:00:12Z',
    state: 'queued',
    sender_state: 'connected',
} as const;

afterEach(() => {
    vi.useRealTimers();
});

it.each([
    ['2036-11-10T10:00:12Z', 'dikirim dalam 0:12'],
    ['2036-11-10T10:01:15Z', 'dikirim dalam 1:15'],
    ['2036-11-10T10:00:00Z', 'segera dikirim'],
    ['2036-11-10T09:59:59Z', 'segera dikirim'],
])('D-912: jadwal %s berbunyi %s', (scheduled_at, text) => {
    expect(formatWhatsappSchedule({ ...ROW, scheduled_at }, BASE_TIME)).toBe(
        text,
    );
});

it.each(['disconnected', 'needs_pairing'] as const)(
    'D-912: pengirim %s menunggu WhatsApp tersambung',
    (sender_state) => {
        expect(
            formatWhatsappSchedule({ ...ROW, sender_state }, BASE_TIME),
        ).toBe('menunggu WhatsApp tersambung');
    },
);

it('D-912: pesan yang sedang dikirim tidak mempunyai jadwal, termasuk saat pengirim terputus', () => {
    expect(
        formatWhatsappSchedule(
            { ...ROW, state: 'attempted', sender_state: 'disconnected' },
            BASE_TIME,
        ),
    ).toBe('—');
});

it('D-909: hitung mundur mengikuti checkedAt meski jam peramban lebih cepat satu jam', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2036-11-10T11:00:00Z'));
    const { result, unmount } = renderHook(() =>
        useWhatsappQueueClock(CHECKED_AT),
    );

    expect(formatWhatsappSchedule(ROW, result.current)).toBe(
        'dikirim dalam 0:12',
    );
    act(() => {
        vi.advanceTimersByTime(5000);
    });
    expect(formatWhatsappSchedule(ROW, result.current)).toBe(
        'dikirim dalam 0:07',
    );
    act(() => {
        vi.advanceTimersByTime(7000);
    });
    expect(formatWhatsappSchedule(ROW, result.current)).toBe('segera dikirim');

    unmount();
    expect(vi.getTimerCount()).toBe(0);
});
