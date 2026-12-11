import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import PasswordInput from '@/components/password-input';

afterEach(() => {
    cleanup();
});

// DL-57 (b1), design/04-components/01-buttons-forms.md §7 (tombol tampil/sembunyikan), design/06-accessibility.md §Fokus keyboard (Keyboard 2.1.1), design/02-design-tokens.md §4 (--ring, 2px, jarak 2px).
describe('PasswordInput (DL-57 b1)', () => {
    it('tombol tampil/sembunyikan terjangkau Tab (tanpa tabindex negatif)', () => {
        render(<PasswordInput aria-label="Password" />);

        const toggle = screen.getByRole('button', {
            name: 'Tampilkan password',
        });

        expect(toggle.getAttribute('tabindex')).toBeNull();
        expect(toggle.tabIndex).toBe(0);
    });

    it('mengganti tipe input dan label tombol saat ditekan', () => {
        render(<PasswordInput aria-label="Password" />);

        const input = screen.getByLabelText('Password');

        expect(input.getAttribute('type')).toBe('password');

        fireEvent.click(
            screen.getByRole('button', { name: 'Tampilkan password' }),
        );

        expect(input.getAttribute('type')).toBe('text');
        expect(
            screen.getByRole('button', { name: 'Sembunyikan password' }),
        ).not.toBeNull();
    });

    it('D-252: tombol memakai Button kit (ghost ikon) setinggi input 44px di ponsel', () => {
        render(<PasswordInput aria-label="Password" />);

        const toggle = screen.getByRole('button', {
            name: 'Tampilkan password',
        });

        expect(toggle.getAttribute('data-slot')).toBe('button');
        expect(toggle.className).toContain('size-11');
        expect(toggle.className).toContain('md:size-10');
    });

    it('cincin fokus tombol memakai token --ring 2px berjarak 2px, bukan ukuran mentah', () => {
        render(<PasswordInput aria-label="Password" />);

        const toggle = screen.getByRole('button', {
            name: 'Tampilkan password',
        });

        expect(toggle.className).toContain('focus-visible:outline-solid');
        expect(toggle.className).toContain('focus-visible:outline-2');
        expect(toggle.className).toContain('focus-visible:outline-offset-2');
        expect(toggle.className).toContain('focus-visible:outline-ring');
        expect(toggle.className).not.toContain('ring-[3px]');
        expect(toggle.className).not.toContain('ring-ring/50');
    });
});
