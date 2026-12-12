import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { NowServingNumber } from '@/components/queue/now-serving-number';

// Harapan dari domains/05-queue/ui.md §2 `staff/queue/show` (angka kanan "Sedang dilayani N"), design/03-layout-navigation.md §5 butir 4 (label
// 14px abu + nilai 20–24px/700 `tabular-nums`), domains/05-queue/backend.md §5 D-148 (`now_serving_number` null → "—") dan
// D-149 butir 2.
afterEach(() => cleanup());

describe('NowServingNumber (domains/05-queue/ui.md §2, D-148, D-149)', () => {
    it('menampilkan label "Sedang dilayani" dan nomor yang sedang diperiksa', () => {
        render(<NowServingNumber value={4} />);

        const block = document.querySelector('[data-test="now-serving"]');
        const value = screen.getByText('4', {
            selector: '[data-test="now-serving-value"]',
        });

        expect(block?.textContent).toContain('Sedang dilayani');
        expect(screen.getByText('Sedang dilayani').className).toContain(
            'text-muted-foreground',
        );
        expect(value.className).toContain('text-2xl');
        expect(value.className).toContain('font-bold');
        expect(value.className).toContain('tabular-nums');
    });

    it('null (belum ada yang diperiksa) menampilkan "—"', () => {
        render(<NowServingNumber value={null} />);

        expect(
            document.querySelector('[data-test="now-serving-value"]')
                ?.textContent,
        ).toBe('—');
    });
});
