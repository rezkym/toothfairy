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

import Login from '@/pages/auth/login';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `auth/login`) dan D-61 (teks), D-73/DL-57 b3 (galat nomor tidak valid di bawah field),
// D-201 (link "Lupa password?"), AUTH-13 (terkunci rate limit). Kerangka (h1 dari layout) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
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
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    state.errors = {};
});
afterEach(() => cleanup());

describe('auth/login (AUTH-02, AUTH-03, AUTH-13, D-61)', () => {
    it('TC-06, AUTH-02: halaman login berisi Nomor HP, Password, tombol Masuk, link Daftar, dan link Lupa password? (D-201)', () => {
        render(<Login />);

        expect(document.querySelector('title')?.textContent).toBe('Masuk');
        expect(Login.layout).toEqual({
            title: 'Masuk',
            description: 'Masukkan nomor HP dan password Anda.',
        });

        const phone = screen.getByLabelText('Nomor HP');
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('tel');
        expect(
            document.getElementById('password')?.getAttribute('autocomplete'),
        ).toBe('current-password');
        expect(screen.getByText('Password')).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Masuk' })
                .getAttribute('data-test'),
        ).toBe('login-button');
        expect(screen.getByText(/Belum punya akun\?/)).not.toBeNull();
        expect(
            screen.getByRole('link', { name: 'Daftar' }).getAttribute('href'),
        ).toBe('/register');
        expect(
            screen
                .getByRole('link', { name: 'Lupa password?' })
                .getAttribute('href'),
        ).toBe('/forgot-password');

        expect(screen.queryByText('Ingat saya')).toBeNull();
        expect(document.querySelector('input[name="remember"]')).toBeNull();
        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
    });

    it('AUTH-02, domains/01-auth-account/ui.md §5: gagal login menampilkan alert danger netral di atas field', () => {
        state.errors = { credentials: 'Nomor HP atau password salah.' };
        render(<Login />);

        const alerts = document.querySelectorAll('[role="alert"]');
        expect(alerts).toHaveLength(1);
        expect(alerts[0].textContent).toBe('Nomor HP atau password salah.');

        // Alert berada di atas field Nomor HP (urutan visual = urutan DOM).
        const phone = document.getElementById('phone') as HTMLElement;
        expect(
            alerts[0].compareDocumentPosition(phone) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('AUTH-13, domains/01-auth-account/ui.md §5: percobaan keenam menampilkan alert warning dengan sisa waktu', () => {
        state.errors = {
            throttle:
                'Terlalu banyak percobaan masuk. Coba lagi dalam 43 detik.',
        };
        render(<Login />);

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.textContent).toBe(
            'Terlalu banyak percobaan masuk. Coba lagi dalam 43 detik.',
        );
        // Nada warning (design/04-components/02-cards-alerts-badges.md §3): role status (bukan alert) dan tepi warning.
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.getAttribute('data-variant')).toBe('warning');
        expect(screen.queryByText('Nomor HP atau password salah.')).toBeNull();
        expect(document.querySelector('[role="alert"]')).toBeNull();
    });

    it('DL-57 (b3), design/04-components/01-buttons-forms.md §5: nomor HP berformat tidak valid menampilkan galat di bawah field, bukan alert kredensial', () => {
        state.errors = {
            phone: 'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
        };
        render(<Login />);

        const phone = document.getElementById('phone') as HTMLElement;
        const error = document.getElementById('phone-error') as HTMLElement;
        const password = document.getElementById('password') as HTMLElement;

        expect(error.textContent).toBe(
            'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
        );
        expect(phone.getAttribute('aria-invalid')).toBe('true');
        expect(phone.getAttribute('aria-describedby')).toBe('phone-error');
        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
        expect(screen.queryByText('Nomor HP atau password salah.')).toBeNull();

        // Galat di bawah field Nomor HP dan sebelum Password; Password tidak ikut ditandai salah.
        expect(
            phone.compareDocumentPosition(error) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            error.compareDocumentPosition(password) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(password.getAttribute('aria-invalid')).toBeNull();
    });
});
