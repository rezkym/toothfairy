import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Input } from '@/components/ui/input';

afterEach(() => cleanup());

// D-238 butir 3, design/04-components/01-buttons-forms.md §3 (kolom isian 40px, ponsel 44px), DL-52 (input ponsel 16px): bawaan kit h-9 (36px) diperbaiki.
describe('Input ukuran bawaan (D-238 butir 3)', () => {
    it('memuat h-11 md:h-10, bukan h-9', () => {
        render(<Input aria-label="Nomor HP" />);
        const { className } = screen.getByLabelText('Nomor HP');

        expect(className).toContain('h-11');
        expect(className).toContain('md:h-10');
        expect(className).not.toMatch(/(^| )h-9( |$)/);
    });

    it('className pemakai tetap bisa menimpa tinggi (twMerge)', () => {
        render(<Input aria-label="Cari" className="h-8" />);

        expect(screen.getByLabelText('Cari').className).toContain('h-8');
    });
});
