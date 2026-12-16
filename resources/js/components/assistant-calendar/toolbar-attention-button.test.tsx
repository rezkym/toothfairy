import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ToolbarAttentionButton } from '@/components/assistant-calendar/toolbar-attention-button';

afterEach(cleanup);

// Harapan: project_doc/domains/08-assistant-calendar/ui.md §2.2 (tombol toolbar "{N} perlu ditangani", pola `ToolbarPendingButton`: Button
// outline sm, titik 8 px `--warning-solid` aria-hidden, teks tabular-nums, 44 px ponsel / 32 px ≥768, aria-label "{N} hal perlu
// ditangani, buka daftar") dan §2.11 (PK-26, D-529).
describe('ToolbarAttentionButton (PK-26, D-529)', () => {
    it('PK-26: teks "{N} perlu ditangani" tabular-nums dan aria-label "{N} hal perlu ditangani, buka daftar"', () => {
        render(<ToolbarAttentionButton count={3} onOpen={() => {}} />);

        const button = screen.getByRole('button', {
            name: '3 hal perlu ditangani, buka daftar',
        });

        expect(button.textContent).toBe('3 perlu ditangani');
        expect(button.querySelector('.tabular-nums')?.textContent).toBe(
            '3 perlu ditangani',
        );
        expect(button.getAttribute('data-test')).toBe(
            'calendar-attention-button',
        );
    });

    it('PK-26: Button outline kecil, 44 px di ponsel dan 32 px mulai 768', () => {
        render(<ToolbarAttentionButton count={1} onOpen={() => {}} />);

        const button = screen.getByRole('button');

        expect(button.getAttribute('data-variant')).toBe('outline');
        expect(button.className).toContain('h-11');
        expect(button.className).toContain('md:h-8');
        expect(button.getAttribute('data-toolbar-item')).toBe('attention');
    });

    it('PK-26: titik penanda 8 px warna --warning-solid disembunyikan dari pembaca layar', () => {
        render(<ToolbarAttentionButton count={1} onOpen={() => {}} />);

        const dot = screen
            .getByRole('button')
            .querySelector('[aria-hidden="true"]');

        expect(dot?.className).toContain('size-2');
        expect(dot?.className).toContain('bg-warning-solid');
        expect(dot?.className).toContain('rounded-full');
    });

    it('PK-26: klik memanggil onOpen dengan tombol sebagai pemicu fokus-kembali', () => {
        const onOpen = vi.fn();

        render(<ToolbarAttentionButton count={2} onOpen={onOpen} />);
        const button = screen.getByRole('button');
        fireEvent.click(button);

        expect(onOpen).toHaveBeenCalledWith(button);
    });
});
