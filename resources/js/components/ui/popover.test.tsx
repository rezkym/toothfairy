import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

afterEach(() => {
    cleanup();
});

function renderPopover() {
    render(
        <Popover>
            <PopoverTrigger>Tanggal</PopoverTrigger>
            <PopoverContent>Isi popover</PopoverContent>
        </Popover>,
    );

    return screen.getByRole('button', { name: 'Tanggal' });
}

// Harapan: D-292 (4), D-293 dan design/04-components/04-data-table.md §Pemilih tanggal: popover shadcn dengan bayangan melayang dari token (`--shadow-float`,
// DESIGN.md aturan 7); Esc menutup dan fokus kembali ke pemicu (Radix Popover).
describe('Popover (D-292 (4), D-293)', () => {
    it('tertutup sampai pemicu diklik; isinya memakai bayangan token shadow-float dan latar --popover', () => {
        const trigger = renderPopover();

        expect(screen.queryByText('Isi popover')).toBeNull();

        fireEvent.click(trigger);

        const content = document.querySelector('[data-slot="popover-content"]')!;
        expect(content.textContent).toBe('Isi popover');
        expect(content.className).toContain('shadow-float');
        expect(content.className).toContain('bg-popover');
    });

    it('Esc menutup popover dan fokus kembali ke pemicu', async () => {
        const trigger = renderPopover();
        fireEvent.click(trigger);

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(screen.queryByText('Isi popover')).toBeNull();
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });
});
