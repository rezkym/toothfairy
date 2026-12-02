import { renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { useCurrentUrl } from '@/hooks/use-current-url';

const { page } = vi.hoisted(() => ({ page: { url: '/staff/delegations' } }));

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

afterEach(() => {
    page.url = '/staff/delegations';
});

// Harapan: D-332 §1.6 — tautan menu dokter membawa `?tab=permintaan` bila ada permintaan menunggu; penanda aktif tetap menyala
// di halaman yang sama dengan maupun tanpa query, sehingga yang dibandingkan hanya path.
describe('useCurrentUrl — query pada tautan (D-332)', () => {
    it('tautan dengan query aktif di halaman tanpa query dan dengan query lain', () => {
        const { result, rerender } = renderHook(() => useCurrentUrl());

        expect(
            result.current.isCurrentUrl('/staff/delegations?tab=permintaan'),
        ).toBe(true);

        page.url = '/staff/delegations?tab=permintaan&q=sari';
        rerender();

        expect(
            result.current.isCurrentUrl('/staff/delegations?tab=permintaan'),
        ).toBe(true);
        expect(result.current.isCurrentUrl('/staff/delegations')).toBe(true);
    });

    it('path lain tetap tidak aktif; awalan path memakai path tanpa query', () => {
        const { result } = renderHook(() => useCurrentUrl());

        expect(result.current.isCurrentUrl('/staff/assistants?tab=x')).toBe(
            false,
        );
        expect(
            result.current.isCurrentUrl(
                '/staff/delegations?tab=permintaan',
                undefined,
                true,
            ),
        ).toBe(true);
    });
});
