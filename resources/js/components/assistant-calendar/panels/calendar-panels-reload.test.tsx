import { cleanup, render, waitFor } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels';
import {
    detailFixture,
    jsonResponse,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { AssistantCalendar } from '@/types/assistant-calendar';

vi.mock('@inertiajs/react', () => ({
    router: { post: vi.fn(), patch: vi.fn(), put: vi.fn() },
    Link: ({ href, children }: { href: string; children: never }) => (
        <a href={href}>{children}</a>
    ),
}));

// Harapan: keputusan orchestrator B8 (urut ulang = detail dimuat ulang) dengan saran R2b S4: muat ulang lewat token, tanpa
// memasang ulang seluruh `CalendarPanels` (state lokal panel tetap, tanpa gerak masuk ulang).
const CALENDAR: AssistantCalendar = {
    timezone: 'Asia/Jakarta',
    today: '2026-11-30',
    axis: { start_hour: 8, end_hour: 17 },
    appointment_count: 0,
    columns: [],
};

const fetchMock = vi.fn(async () => jsonResponse(detailFixture()));

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);

    if (!('ResizeObserver' in window)) {
        Object.assign(window, {
            ResizeObserver: class {
                observe(): void {}
                unobserve(): void {}
                disconnect(): void {}
            },
        });
    }
});

afterEach(() => {
    cleanup();
    fetchMock.mockClear();
    vi.unstubAllGlobals();
});

function panels(detailReloadToken: number) {
    return (
        <TooltipProvider>
            <CalendarPanels
                state={{
                    stack: [{ type: 'detail', appointment_id: 12 }],
                    trigger: null,
                }}
                familyRelationships={[]}
                cancellationCutoffMinutes={60}
                onStateChange={vi.fn()}
                onClose={vi.fn()}
                onChanged={vi.fn()}
                onSavingChange={vi.fn()}
                calendar={CALENDAR}
                onMoveRequest={vi.fn()}
                detailReloadToken={detailReloadToken}
            />
        </TooltipProvider>
    );
}

describe('CalendarPanels — token muat ulang detail (B8 urut ulang, R2b S4)', () => {
    it('token naik = detail diambil ulang tanpa memasang ulang panel; token sama tidak mengambil ulang', async () => {
        const { rerender } = render(panels(0));

        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));

        const panelBefore = document.querySelector(
            '[data-test="calendar-panel-detail"]',
        );

        rerender(panels(0));
        rerender(panels(1));

        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
        expect(
            document.querySelector('[data-test="calendar-panel-detail"]'),
        ).toBe(panelBefore);
    });
});
