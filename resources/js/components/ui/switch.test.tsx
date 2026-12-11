import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { Switch } from '@/components/ui/switch';

// Harapan: D-183 (a) — switch tanpa paket = `<button type="button" role="switch" aria-checked>`; warna aktif `--primary`
// (DESIGN.md "teal untuk aksi"), mati berlatar kartu + tepi `--input` (≥3:1, design/02-design-tokens.md §4), nonaktif berlatar `--muted`;
// fokus D-114 (design/06-accessibility.md §Fokus keyboard); keyboard bawaan tombol (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis).
afterEach(() => cleanup());

describe('Switch (D-183 a)', () => {
    it('berperan switch dengan aria-checked mengikuti checked dan type button', () => {
        const { rerender } = render(
            <Switch aria-label="Keluhan" checked={false} />,
        );
        const control = screen.getByRole('switch', { name: 'Keluhan' });

        expect(control.tagName).toBe('BUTTON');
        expect(control.getAttribute('type')).toBe('button');
        expect(control.getAttribute('aria-checked')).toBe('false');

        rerender(<Switch aria-label="Keluhan" checked />);

        expect(control.getAttribute('aria-checked')).toBe('true');
    });

    it('klik memanggil onCheckedChange dengan nilai kebalikan', () => {
        const onCheckedChange = vi.fn();
        render(
            <Switch
                aria-label="Keluhan"
                checked={false}
                onCheckedChange={onCheckedChange}
            />,
        );

        fireEvent.click(screen.getByRole('switch'));

        expect(onCheckedChange).toHaveBeenCalledWith(true);
    });

    it('nonaktif tidak memanggil onCheckedChange dan memakai latar --muted', () => {
        const onCheckedChange = vi.fn();
        render(
            <Switch
                aria-label="Keluhan"
                checked
                disabled
                onCheckedChange={onCheckedChange}
            />,
        );
        const control = screen.getByRole('switch');

        fireEvent.click(control);

        expect(onCheckedChange).not.toHaveBeenCalled();
        expect((control as HTMLButtonElement).disabled).toBe(true);
        expect(control.className).toContain('disabled:bg-muted');
    });

    it('token warna: aktif bg-primary, mati bg-card + border-input, cincin fokus D-114', () => {
        const { rerender } = render(
            <Switch aria-label="Keluhan" checked />,
        );
        const control = screen.getByRole('switch');

        expect(control.className).toContain('bg-primary');
        expect(control.className).toContain('focus-visible:outline-ring');
        expect(control.className).toContain('focus-visible:outline-offset-2');

        rerender(<Switch aria-label="Keluhan" checked={false} />);

        expect(control.className).toContain('bg-card');
        expect(control.className).toContain('border-input');
    });
});
