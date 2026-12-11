import { renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { usePanelStack } from '@/components/assistant-calendar/panels/use-panel-stack';

// Harapan dari domains/08-assistant-calendar/ui.md §3.8 (keputusan user 5 Des 2026, D-399): saat seluruh tumpukan panel tertutup, fokus kembali ke
// pemicu HANYA bila fokus hilang (body/null, elemen terlepas dari DOM, atau masih di dalam panel). Perpindahan fokus
// yang disengaja aplikasi ke elemen terhubung di luar panel (kartu baru walk-in sukses, N2) tidak ditimpa.
let trigger: HTMLButtonElement;
let outside: HTMLButtonElement;
let insidePanel: HTMLButtonElement;

beforeEach(() => {
    trigger = document.createElement('button');
    outside = document.createElement('button');
    const panel = document.createElement('div');
    panel.setAttribute('data-test', 'calendar-panel-walk-in');
    insidePanel = document.createElement('button');
    panel.appendChild(insidePanel);
    document.body.append(trigger, outside, panel);
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.replaceChildren();
});

function returnFocusWithEmptyStack(): void {
    const { result } = renderHook(() =>
        usePanelStack({
            state: { stack: [], trigger },
            onStateChange: () => {},
            onClose: () => {},
        }),
    );

    result.current.returnFocus('0-walk-in', null);
}

describe('usePanelStack.returnFocus — tumpukan kosong (domains/08-assistant-calendar/ui.md §3.8, D-399)', () => {
    it('fokus di body: kembali ke pemicu', () => {
        (document.activeElement as HTMLElement | null)?.blur();

        returnFocusWithEmptyStack();

        expect(document.activeElement).toBe(trigger);
    });

    it('activeElement null: kembali ke pemicu', () => {
        vi.spyOn(document, 'activeElement', 'get').mockReturnValue(null);
        const focus = vi.spyOn(trigger, 'focus');

        returnFocusWithEmptyStack();

        expect(focus).toHaveBeenCalledTimes(1);
    });

    it('fokus masih di dalam panel yang ditutup: kembali ke pemicu', () => {
        insidePanel.focus();
        expect(document.activeElement).toBe(insidePanel);

        returnFocusWithEmptyStack();

        expect(document.activeElement).toBe(trigger);
    });

    it('elemen fokus sudah terlepas dari DOM: kembali ke pemicu', () => {
        const detached = document.createElement('button');
        vi.spyOn(document, 'activeElement', 'get').mockReturnValue(detached);
        const focus = vi.spyOn(trigger, 'focus');

        returnFocusWithEmptyStack();

        expect(focus).toHaveBeenCalledTimes(1);
    });

    it('fokus sudah dipindah aplikasi ke elemen terhubung di luar panel (kartu baru, N2): tidak ditimpa', () => {
        outside.focus();

        returnFocusWithEmptyStack();

        expect(document.activeElement).toBe(outside);
    });

    it('fokus sudah di pemicu: tetap di pemicu', () => {
        trigger.focus();

        returnFocusWithEmptyStack();

        expect(document.activeElement).toBe(trigger);
    });
});
