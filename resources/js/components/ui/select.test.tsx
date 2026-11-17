import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Select, SelectTrigger, SelectValue } from '@/components/ui/select';

afterEach(() => cleanup());

// D-238 butir 3, design/04 §2 (kolom isian 40px, ponsel 44px): trigger Select default sejajar dengan Input; sm tidak berubah.
function renderTrigger(size?: 'sm' | 'default') {
    render(
        <Select>
            <SelectTrigger aria-label="Role" size={size}>
                <SelectValue placeholder="Pilih" />
            </SelectTrigger>
        </Select>,
    );

    return screen.getByRole('combobox', { name: 'Role' });
}

describe('Select ukuran bawaan (D-238 butir 3)', () => {
    it('trigger default memuat h-11 dan md:h-10, bukan h-9', () => {
        const { className } = renderTrigger();

        expect(className).toContain('data-[size=default]:h-11');
        expect(className).toContain('md:data-[size=default]:h-10');
        expect(className).not.toContain('data-[size=default]:h-9');
    });

    it('trigger sm tetap h-8 (tidak berubah)', () => {
        const { className } = renderTrigger('sm');

        expect(className).toContain('data-[size=sm]:h-8');
    });
});
