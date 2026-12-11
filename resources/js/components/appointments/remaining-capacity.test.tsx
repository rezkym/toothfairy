import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { RemainingCapacity } from '@/components/appointments/remaining-capacity';

// Harapan dari domains/04-booking/ui.md §3.1 (kolom kanan kartu sesi) dan D-107 butir 3d (sisa negatif dijepit 0 hanya di tampilan).
afterEach(() => cleanup());

describe('RemainingCapacity (domains/04-booking/ui.md §3.1)', () => {
    it('menampilkan "3 dari 5" tabular-nums beserta label "sisa kuota"', () => {
        render(<RemainingCapacity remaining={3} capacity={5} />);

        const value = screen.getByText('3 dari 5');

        expect(value.className).toContain('tabular-nums');
        expect(value.className).toContain('font-semibold');
        expect(screen.getByText('sisa kuota').className).toContain(
            'text-muted-foreground',
        );
    });

    it('nol yang nyata ditulis "0" (design/04-components/05-overlays-feedback.md §8)', () => {
        render(<RemainingCapacity remaining={0} capacity={5} />);

        expect(screen.getByText('0 dari 5')).toBeTruthy();
    });

    it('D-107 3d: sisa negatif dijepit 0 di tampilan', () => {
        render(<RemainingCapacity remaining={-1} capacity={5} />);

        expect(screen.getByText('0 dari 5')).toBeTruthy();
        expect(screen.queryByText('-1 dari 5')).toBeNull();
    });
});
