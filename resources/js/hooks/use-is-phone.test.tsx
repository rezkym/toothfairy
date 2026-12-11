import { act, cleanup, renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { useIsPhone } from '@/hooks/use-is-phone';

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

// design/02-design-tokens.md §11: ponsel = di bawah 768px; design/04-components/05-overlays-feedback.md §2: sheet penuh layar dari bawah.
describe('useIsPhone', () => {
    it('false di lebar tablet ke atas, memakai batas 767px', () => {
        const { result } = renderHook(() => useIsPhone());

        expect(result.current).toBe(false);
        expect(mocks.query).toBe('(max-width: 767px)');
    });

    it('true di lebar ponsel', () => {
        mocks.matches = true;

        const { result } = renderHook(() => useIsPhone());

        expect(result.current).toBe(true);
    });

    it('mengikuti perubahan lebar layar dan berhenti mendengar saat dilepas', () => {
        const { result, unmount } = renderHook(() => useIsPhone());

        act(() => {
            mocks.matches = true;
            mocks.listeners.forEach((callback) => callback());
        });

        expect(result.current).toBe(true);

        unmount();

        expect(mocks.listeners.size).toBe(0);
    });
});
