import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import ConfirmPassword from '@/pages/auth/confirm-password';

// Harapan dari D-69 (teks halaman kit berbahasa Indonesia), design/04-components/01-buttons-forms.md §5 (galat di bawah field, aria-describedby), AUTH-14.
// Kerangka auth (auth-shell, h1 dari layout) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Form: ({
        children,
        action,
        method,
    }: {
        children: (form: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        action?: string;
        method?: string;
    }) => (
        <form action={action} data-method={method}>
            {children({ processing: false, errors: state.errors })}
        </form>
    ),
}));

beforeEach(() => {
    state.errors = {};
});
afterEach(() => cleanup());

describe('auth/confirm-password (AUTH-14, D-69)', () => {
    it('AUTH-14, D-69: judul, deskripsi, label, dan tombol berbahasa Indonesia', () => {
        render(<ConfirmPassword />);

        expect(document.querySelector('title')?.textContent).toBe(
            'Konfirmasi password',
        );
        expect(ConfirmPassword.layout).toEqual({
            title: 'Konfirmasi password',
            description:
                'Demi keamanan, masukkan password Anda sebelum melanjutkan.',
        });

        const password = document.getElementById('password') as HTMLElement;
        expect(screen.getByText('Password')).not.toBeNull();
        expect(password.getAttribute('autocomplete')).toBe('current-password');
        expect(password.hasAttribute('placeholder')).toBe(false);
        expect(
            screen
                .getByRole('button', { name: 'Konfirmasi' })
                .getAttribute('data-test'),
        ).toBe('confirm-password-button');
        expect(screen.queryByText(/Confirm password/)).toBeNull();
        expect(screen.queryByText(/secure area/)).toBeNull();
    });

    it('AUTH-14, design/04-components/01-buttons-forms.md §5: password salah menampilkan galat di bawah field dengan aria-describedby', () => {
        state.errors = { password: 'Password salah.' };
        render(<ConfirmPassword />);

        const password = document.getElementById('password') as HTMLElement;
        expect(document.getElementById('password-error')?.textContent).toBe(
            'Password salah.',
        );
        expect(password.getAttribute('aria-invalid')).toBe('true');
        expect(password.getAttribute('aria-describedby')).toBe(
            'password-error',
        );
        expect(
            screen.queryByText(/provided password was incorrect/),
        ).toBeNull();
    });
});
