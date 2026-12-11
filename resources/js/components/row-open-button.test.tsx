import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { RowOpenButton } from '@/components/row-open-button';

// Sumber harapan: D-255 (nama baris = Button kit, target sentuh 44px di ponsel) dan design/04-components/03-tables-lists.md §Aksi baris: tinggi mengikuti isi di
// semua lebar, karena ukuran bawaan kit memberi `md:h-10` yang membuat nama panjang menimpa baris di bawahnya.
afterEach(() => cleanup());

describe('RowOpenButton', () => {
    it('tinggi mengikuti isi di ponsel dan md ke atas, target sentuh 44px di ponsel', () => {
        render(<RowOpenButton>Siti Aminah</RowOpenButton>);

        const classes = screen.getByRole('button').className.split(' ');

        expect(classes).toContain('h-auto');
        expect(classes).toContain('md:h-auto');
        expect(classes).toContain('min-h-11');
    });

    it('tombol kit varian link, bukan submit', () => {
        render(<RowOpenButton>Siti Aminah</RowOpenButton>);

        const button = screen.getByRole('button');

        expect(button.getAttribute('type')).toBe('button');
        expect(button.getAttribute('data-slot')).toBe('button');
    });
});
