import { act, cleanup, fireEvent, render } from '@testing-library/react';
import { useEffect, useState } from 'react';

import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels';
import { TooltipProvider } from '@/components/ui/tooltip';
import type {
    AssistantCalendar,
    CalendarPanelEntry,
    CalendarPanelsProps,
    CalendarPanelsState,
} from '@/types/assistant-calendar';

/** Spy callback `CalendarPanelsProps` untuk test (bukan kode produksi). */
export type PanelSpies = Pick<
    CalendarPanelsProps,
    'onClose' | 'onStateChange' | 'onChanged' | 'onSavingChange'
> &
    Partial<Pick<CalendarPanelsProps, 'onMoveRequest' | 'calendar'>>;

/** Kalender tanpa kolom bila test tidak membutuhkan props kalender (field wajib sejak putaran integrasi). */
const EMPTY_CALENDAR: AssistantCalendar = {
    timezone: 'Asia/Jakarta',
    today: '2026-11-30',
    axis: { start_hour: 8, end_hour: 17 },
    appointment_count: 0,
    columns: [],
};

/** Halaman tiruan pemilik tumpukan: meneruskan perubahan ke state seperti `staff/assistant-dashboard`. */
function Harness({
    stack,
    trigger,
    spies,
}: {
    stack: CalendarPanelEntry[];
    trigger: HTMLElement;
    spies: PanelSpies;
}) {
    // Halaman membuka panel satu per satu (klik kartu, lalu tombol di panel); test meniru urutan itu agar tiap Dialog
    // Radix terpasang sesudah panel di bawahnya, seperti di aplikasi.
    const [state, setState] = useState<CalendarPanelsState>({
        stack: stack.slice(0, 1),
        trigger,
    });
    const [openedCount, setOpenedCount] = useState(1);

    useEffect(() => {
        if (openedCount < stack.length) {
            setState({ stack: stack.slice(0, openedCount + 1), trigger });
            setOpenedCount(openedCount + 1);
        }
    }, [openedCount, stack, trigger]);

    return (
        <CalendarPanels
            state={state}
            familyRelationships={[{ value: 'child', label: 'Anak' }]}
            cancellationCutoffMinutes={60}
            onStateChange={(next) => {
                spies.onStateChange(next);
                setState(next);
            }}
            onClose={() => {
                spies.onClose();
                setState({ stack: [], trigger });
            }}
            onChanged={spies.onChanged}
            onSavingChange={spies.onSavingChange}
            // Kunci yang diberikan eksplisit `undefined` diteruskan apa adanya (test "halaman tidak memberi onMoveRequest").
            onMoveRequest={
                ('onMoveRequest' in spies
                    ? spies.onMoveRequest
                    : () => {}) as CalendarPanelsProps['onMoveRequest']
            }
            calendar={spies.calendar ?? EMPTY_CALENDAR}
        />
    );
}

/** `ExpandableText` (panel riwayat) mengukur teks lewat ResizeObserver, yang tidak ada di jsdom. */
class ResizeObserverStub {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
}

export function renderPanels(stack: CalendarPanelEntry[], spies: PanelSpies) {
    if (!('ResizeObserver' in window)) {
        Object.assign(window, { ResizeObserver: ResizeObserverStub });
    }

    const trigger = document.createElement('button');
    trigger.textContent = 'Kartu pasien';
    document.body.appendChild(trigger);
    trigger.focus();

    return {
        trigger,
        // `TooltipProvider` dipasang sekali di `app.tsx`; test memasangnya sendiri.
        ...render(
            <TooltipProvider delayDuration={0}>
                <Harness stack={stack} trigger={trigger} spies={spies} />
            </TooltipProvider>,
        ),
    };
}

/** Radix memasang pendengar pointerdown di luar lapisan sesudah satu tick. */
export async function tick(): Promise<void> {
    await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
}

export function panelElement(kind: string): HTMLElement | null {
    return document.querySelector(`[data-test="calendar-panel-${kind}"]`);
}

/** `cleanup` + buang pemicu yang ditempel langsung ke `body` oleh `renderPanels`. */
export function cleanupPanels(): void {
    cleanup();
    document.body.replaceChildren();
}

/**
 * Klik overlay seperti peramban (pointerdown lalu click): Radix Dialog 1.1 menunda "pointer down outside" sampai
 * `click` menyusul (`deferPointerDownOutside`). Menunggu satu tick agar pendengar Radix sudah terpasang.
 */
export async function clickOverlay(): Promise<void> {
    await tick();
    const overlay = document.querySelector(
        '[data-test="calendar-panels-overlay"]',
    ) as HTMLElement;
    fireEvent.pointerDown(overlay);
    fireEvent.click(overlay);
    await tick();
}
