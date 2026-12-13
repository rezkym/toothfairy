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

import VerifyOtp from '@/pages/auth/verify-otp';

// Harapan dari domains/01-auth-account/ui.md §1, §5 (baris `auth/verify-otp`), D-201 (teks), D-199/D-200 (props), AUTH-11 (kode OTP, sisa percobaan,
// terkunci, kedaluwarsa), design/05-ux-writing.md §15.3 (nomor tersamar). Kerangka (h1 dari layout) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    setLayoutProps: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    setLayoutProps: state.setLayoutProps,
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

const defaults = {
    maskedPhone: '0812••••7890',
    resendAfterSeconds: 43,
    remainingAttempts: 5,
    codeExpired: false,
};

function renderPage(overrides: Partial<typeof defaults> = {}) {
    return render(<VerifyOtp {...defaults} {...overrides} />);
}

beforeEach(() => {
    state.errors = {};
    state.setLayoutProps.mockClear();
});
afterEach(() => cleanup());

describe('auth/verify-otp (AUTH-11, D-200, D-201)', () => {
    it('D-592, D-593, domains/01-auth-account/ui.md §5: batas per menit menampilkan peringatan di atas isian tanpa meminta kode baru', () => {
        const message =
            'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 43 detik.';
        state.errors = { minute_throttle: message };
        renderPage({ remainingAttempts: 2 });

        const alert = screen.getByRole('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.textContent).toBe(message);
        const code = screen.getByLabelText('Kode OTP');
        expect(alert.compareDocumentPosition(code)).toBe(
            Node.DOCUMENT_POSITION_FOLLOWING,
        );
        expect(code.closest('form')).not.toBeNull();
        expect(screen.getByText('Sisa percobaan: 2.')).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Verifikasi' }),
        ).not.toBeNull();
        expect(screen.queryByText('Minta kode baru')).toBeNull();
    });

    it('AUTH-10, domains/01-auth-account/ui.md §5: halaman verifikasi berisi nomor tersamar, satu input OTP, sisa percobaan, hitung mundur, dan satu tombol', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Verifikasi kode',
        );
        expect(VerifyOtp.layout).toEqual({ title: 'Verifikasi kode' });
        expect(state.setLayoutProps).toHaveBeenCalledWith({
            description: 'Kode dikirim ke 0812••••7890.',
        });

        const code = screen.getByLabelText('Kode OTP');
        expect(code.getAttribute('autocomplete')).toBe('one-time-code');
        expect(code.getAttribute('inputmode')).toBe('numeric');
        expect(code.getAttribute('maxlength')).toBe('6');
        expect(
            document.querySelectorAll('input:not([type="hidden"])'),
        ).toHaveLength(1);
        expect(document.getElementById('code-help')?.textContent).toBe(
            'Sisa percobaan: 5.',
        );
        expect(
            document.querySelector('[data-test="otp-resend-countdown"]')
                ?.textContent,
        ).toBe('Kirim ulang dalam 0:43');
        expect(
            screen.queryByRole('link', { name: 'Kirim ulang kode' }),
        ).toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Verifikasi' })
                .getAttribute('data-test'),
        ).toBe('verify-otp-button');
        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            1,
        );
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
    });

    it('AUTH-11, domains/01-auth-account/ui.md §5: nomor tidak terdaftar mendapat tampilan yang sama (sisa percobaan 5, nomor tersamar dari server)', () => {
        renderPage({ maskedPhone: '0899••••2222' });

        expect(state.setLayoutProps).toHaveBeenCalledWith({
            description: 'Kode dikirim ke 0899••••2222.',
        });
        expect(document.getElementById('code-help')?.textContent).toBe(
            'Sisa percobaan: 5.',
        );
    });

    it('AUTH-11, D-200, domains/01-auth-account/ui.md §5: sisa percobaan 0 mengunci verifikasi dengan alert danger dan tombol Minta kode baru', () => {
        renderPage({ remainingAttempts: 0 });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Terlalu banyak percobaan. Minta kode baru.',
        );
        expect(document.getElementById('code')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Verifikasi' })).toBeNull();
        expect(
            document.querySelector('[data-test="otp-resend-countdown"]'),
        ).toBeNull();

        const again = screen.getByRole('link', { name: 'Minta kode baru' });
        expect(again.getAttribute('data-test')).toBe('request-new-otp-link');
        expect(again.getAttribute('href')).toBe('/forgot-password');
    });

    it('AUTH-11, D-200, domains/01-auth-account/ui.md §5: batas percobaan dari server (errors.throttle) menampilkan pesannya di alert danger', () => {
        state.errors = {
            throttle: 'Terlalu banyak percobaan. Minta kode baru.',
        };
        renderPage({ remainingAttempts: 1 });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Terlalu banyak percobaan. Minta kode baru.',
        );
        expect(document.getElementById('code')).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Minta kode baru' })
                .getAttribute('href'),
        ).toBe('/forgot-password');
    });

    it('AUTH-11, D-200, domains/01-auth-account/ui.md §5: kode kedaluwarsa menampilkan alert danger dan tombol Minta kode baru', () => {
        renderPage({ codeExpired: true, remainingAttempts: 0 });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Kode sudah tidak berlaku. Minta kode baru.',
        );
        expect(document.getElementById('code')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Verifikasi' })).toBeNull();
        expect(screen.queryByText(/Sisa percobaan/)).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Minta kode baru' })
                .getAttribute('href'),
        ).toBe('/forgot-password');
    });

    it('domains/01-auth-account/ui.md §5, D-201: setelah hitung mundur habis muncul link Kirim ulang kode menuju halaman lupa password', () => {
        renderPage({ resendAfterSeconds: 0 });

        expect(
            document.querySelector('[data-test="otp-resend-countdown"]'),
        ).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Kirim ulang kode' })
                .getAttribute('href'),
        ).toBe('/forgot-password');
    });
});
