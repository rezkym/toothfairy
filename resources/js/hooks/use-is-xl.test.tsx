import { act, cleanup, renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { useIsXl } from '@/hooks/use-is-xl';

const mocks = vi.hoisted(() => ({
    matches: false,
    listeners: new Set<() => void>(),
    query: '',
}));

beforeEach(() => {
    mocks.matches = false;
    mocks.listeners.clear();
    vi.stubGlobal('matchMedia', (query: string) => {
        mocks.query = query;

        return {
            get matches() {
                return mocks.matches;
            },
            addEventListener: (_: string, callback: () => void) =>
                mocks.listeners.add(callback),
            removeEventListener: (_: string, callback: () => void) =>
                mocks.listeners.delete(callback),
        };
    });
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

// PK-26: toolbar kalender memindah tombol "N perlu ditangani" ke baris kecil di ≥1280px (domains/08-assistant-calendar/ui.md §2.2, §2.11).
describe('useIsXl', () => {
    it('false di bawah 1280px, memakai batas min-width 1280px', () => {
        const { result } = renderHook(() => useIsXl());

        expect(result.current).toBe(false);
        expect(mocks.query).toBe('(min-width: 1280px)');
    });

    it('mengikuti perubahan lebar layar dan berhenti mendengar saat dilepas', () => {
        const { result, unmount } = renderHook(() => useIsXl());

        act(() => {
            mocks.matches = true;
            mocks.listeners.forEach((callback) => callback());
        });

        expect(result.current).toBe(true);

        unmount();

        expect(mocks.listeners.size).toBe(0);
    });
});
