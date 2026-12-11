import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { OdontogramModeSwitch } from '@/components/odontogram/odontogram-mode-switch';
import { Toggle } from '@/components/ui/toggle';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

afterEach(() => cleanup());

// D-251 butir 4, D-238 butir 3, D-245, design/04-components/01-buttons-forms.md §2: ukuran bawaan toggle = 44px di ponsel, 40px mulai 768px (bawaan kit 36px
// diperbaiki), pola `ui/button.tsx`; `sm` dan `lg` tidak berubah; fokus keyboard tetap terlihat (design/06-accessibility.md §Fokus keyboard).
describe('Toggle ukuran bawaan (D-251 butir 4)', () => {
    it('size default memuat h-11 md:h-10 dan min-w-11 md:min-w-10, bukan h-9/min-w-9', () => {
        render(<Toggle>Aktif</Toggle>);
        const { className } = screen.getByRole('button', { name: 'Aktif' });

        expect(className).toContain('h-11');
        expect(className).toContain('md:h-10');
        expect(className).toContain('min-w-11');
        expect(className).toContain('md:min-w-10');
        expect(className).not.toMatch(/(^|\s)h-9(\s|$)/);
        expect(className).not.toMatch(/(^|\s)min-w-9(\s|$)/);
    });

    it('size sm dan lg tidak berubah (pola Button: hanya default yang naik)', () => {
        render(
            <>
                <Toggle size="sm">Kecil</Toggle>
                <Toggle size="lg">Besar</Toggle>
            </>,
        );
        const small = screen.getByRole('button', { name: 'Kecil' }).className;
        const large = screen.getByRole('button', { name: 'Besar' }).className;

        expect(small).toContain('h-8');
        expect(small).toContain('min-w-8');
        expect(large).toContain('h-10');
        expect(large).toContain('min-w-10');
    });

    it('fokus keyboard tetap punya cincin fokus dan elemen bisa difokus', () => {
        render(<Toggle>Aktif</Toggle>);
        const button = screen.getByRole('button', { name: 'Aktif' });

        button.focus();

        expect(document.activeElement).toBe(button);
        expect(button.className).toContain('focus-visible:outline-2');
        expect(button.className).toContain('focus-visible:outline-ring');
        expect(button.className).toContain('focus-visible:outline-offset-2');
    });
});

describe('ToggleGroupItem mewarisi ukuran baru', () => {
    it('item tanpa kelas ukuran sendiri memakai h-11 md:h-10', () => {
        render(
            <ToggleGroup type="single" aria-label="Uji">
                <ToggleGroupItem value="a">Satu</ToggleGroupItem>
            </ToggleGroup>,
        );
        const { className } = screen.getByRole('radio', { name: 'Satu' });

        expect(className).toContain('h-11');
        expect(className).toContain('md:h-10');
        expect(className).not.toMatch(/(^|\s)h-9(\s|$)/);
    });

    it('pemakai yang memasang ukuran sendiri (saklar mode odontogram) tetap h-11 md:h-10 px-4, tanpa h-9', () => {
        render(<OdontogramModeSwitch mode="permanent" onChange={() => {}} />);

        for (const item of screen.getAllByRole('radio')) {
            expect(item.className).toContain('h-11');
            expect(item.className).toContain('md:h-10');
            expect(item.className).toContain('px-4');
            expect(item.className).not.toMatch(/(^|\s)h-9(\s|$)/);
        }
    });
});
