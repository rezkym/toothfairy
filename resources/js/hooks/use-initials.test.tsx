import { renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vite-plus/test';

import { useInitials } from '@/hooks/use-initials';

describe('useInitials (D-240: karakterisasi sebelum dan sesudah refactor)', () => {
    it.each([
        ['', ''],
        ['   ', ''],
        ['rezky', 'R'],
        ['  Siti   Aminah  ', 'SA'],
        ['Muhammad Ali Akbar', 'MA'],
        ['𐐨na Budi', '𐐀B'],
    ])('D-240: nama %s tetap memberi inisial %s', (name, expected) => {
        const { result, unmount } = renderHook(() => useInitials());

        expect(result.current(name)).toBe(expected);
        unmount();
    });

    it('D-240: identitas fungsi tetap sama setelah render ulang', () => {
        const { result, rerender, unmount } = renderHook(() => useInitials());
        const before = result.current;

        rerender();

        expect(result.current).toBe(before);
        unmount();
    });
});
