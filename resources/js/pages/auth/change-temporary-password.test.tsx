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

import ChangeTemporaryPassword from '@/pages/auth/change-temporary-password';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `auth/change-temporary-password`), D-63 (teks), D-62 (kontrak galat), AUTH-07, TC-09 (alert
// warning percobaan ke-6). Kerangka (h1 dari layout, tanpa nav/menu pengguna) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { flushAll: vi.fn() },
    Form: ({
        children,
        action,
        method,
        className,
    }: {
        children: (form: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        action?: string;
        method?: string;
        className?: string;
    }) => (
        <form action={action} data-method={method} className={className}>
            {children({ processing: false, errors: state.errors })}
        </form>
    ),
    Link: ({
        href,
        children,
        as: _as,
        ...props
    }: {
        href: string | { url: string; method?: string };
        children: ReactNode;
        as?: string;
    }) => {
        const target = typeof href === 'string' ? { url: href } : href;

        return (
            <button
                type="button"
                data-href={target.url}
                data-method={target.method}
                {...props}
            >
                {children}
            </button>
        );
    },
}));

function renderPage() {
    return render(<ChangeTemporaryPassword passwordRules="minlength: 8;" />);
}

beforeEach(() => {
    state.errors = {};
});
afterEach(() => cleanup());

describe('auth/change-temporary-password (AUTH-07, D-62, D-63)', () => {
    it('AUTH-07, domains/01-auth-account/ui.md §3: halaman berisi alert info, dua field password, tombol utama, dan link Keluar', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Buat password baru',
        );
        expect(ChangeTemporaryPassword.layout).toEqual({
            title: 'Buat password baru',
        });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.textContent).toBe(
            'Akun Anda memakai password sementara. Buat password baru untuk melanjutkan.',
        );
        expect(document.querySelectorAll('[data-slot="alert"]')).toHaveLength(
            1,
        );

        const password = document.getElementById('password') as HTMLElement;
        const confirmation = document.getElementById(
            'password_confirmation',
        ) as HTMLElement;
        expect(screen.getByText('Password baru')).not.toBeNull();
        expect(screen.getByText('Ulangi password')).not.toBeNull();
        expect(password.getAttribute('autocomplete')).toBe('new-password');
        expect(confirmation.getAttribute('autocomplete')).toBe('new-password');
        expect(password.getAttribute('passwordrules')).toBe('minlength: 8;');
        expect(
            screen
                .getByRole('button', { name: 'Simpan dan lanjutkan' })
                .getAttribute('data-test'),
        ).toBe('change-temporary-password-button');
        expect(screen.queryByText('Password saat ini')).toBeNull();
    });

    it('AUTH-07, D-63: "Keluar" adalah tombol POST ke logout', () => {
        renderPage();

        const logout = screen.getByRole('button', { name: 'Keluar' });
        expect(logout.getAttribute('data-test')).toBe(
            'temporary-logout-button',
        );
        expect(logout.getAttribute('data-href')).toBe('/logout');
        expect(logout.getAttribute('data-method')).toBe('post');
    });

    it('AUTH-07, D-62: galat aturan atau konfirmasi tampil di bawah field password dan terhubung lewat aria-describedby', () => {
        state.errors = { password: 'Konfirmasi password tidak sama.' };
        renderPage();

        const password = document.getElementById('password') as HTMLElement;
        expect(document.getElementById('password-error')?.textContent).toBe(
            'Konfirmasi password tidak sama.',
        );
        expect(password.getAttribute('aria-invalid')).toBe('true');
        expect(password.getAttribute('aria-describedby')).toBe(
            'password-error',
        );
        expect(document.querySelector('[role="alert"]')).toBeNull();
    });

    it('AUTH-07, TC-09, D-62: percobaan keenam menampilkan alert warning dengan sisa waktu', () => {
        state.errors = {
            throttle:
                'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.',
        };
        renderPage();

        const alerts = document.querySelectorAll('[data-slot="alert"]');
        expect(alerts).toHaveLength(2);

        const warning = alerts[1];
        expect(warning.textContent).toBe(
            'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.',
        );
        expect(warning.getAttribute('role')).toBe('status');
        expect(warning.getAttribute('data-variant')).toBe('warning');
    });
});
