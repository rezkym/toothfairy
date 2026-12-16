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

import ForgotPassword from '@/pages/auth/forgot-password';

// Harapan dari domains/01-auth-account/ui.md §1, §4 (baris `auth/forgot-password`) dan D-201 (teks), D-199 (jeda/batas permintaan), D-200 (token tidak
// berlaku), D-205 (link kode reset), OPS-08 (WhatsApp bermasalah). Kerangka (h1 dari layout) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    flash: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({ flash: state.flash }),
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
    state.flash = {};
});
afterEach(() => cleanup());

function onlyAlert(): Element {
    const alerts = document.querySelectorAll('[data-slot="alert"]');
    expect(alerts).toHaveLength(1);

    return alerts[0];
}

describe('auth/forgot-password (AUTH-10, D-201)', () => {
    it('AUTH-10, domains/01-auth-account/ui.md §4: halaman lupa password berisi teks WhatsApp, field Nomor HP, tombol Kirim kode, dan link kode reset (D-205)', () => {
        render(<ForgotPassword />);

        expect(document.querySelector('title')?.textContent).toBe(
            'Lupa password',
        );
        expect(ForgotPassword.layout).toEqual({
            title: 'Lupa password',
            description:
                'Masukkan nomor HP akun Anda. Kode dikirim lewat WhatsApp.',
        });

        const phone = screen.getByLabelText('Nomor HP');
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('tel');
        expect(phone.getAttribute('aria-describedby')).toBe('phone-help');
        expect(document.getElementById('phone-help')?.textContent).toBe(
            'Contoh: 0812 3456 7890',
        );
        expect(
            screen
                .getByRole('button', { name: 'Kirim kode' })
                .getAttribute('data-test'),
        ).toBe('request-otp-button');
        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            1,
        );
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Punya kode reset dari klinik?' })
                .getAttribute('href'),
        ).toBe('/reset-code');
    });

    it('OPS-08, domains/01-auth-account/ui.md §5: layanan WhatsApp bermasalah menampilkan alert warning di halaman lupa password', () => {
        state.flash = { deliveryProblem: true };
        render(<ForgotPassword />);

        const alert = onlyAlert();
        expect(alert.textContent).toBe(
            'Pengiriman kode sedang bermasalah. Hubungi asisten klinik.',
        );
        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
    });

    it('AUTH-11, D-199: minta kode lagi sebelum jeda 60 detik menampilkan alert warning dengan sisa detik', () => {
        state.errors = {
            throttle: 'Kirim ulang kode tersedia dalam 43 detik.',
        };
        render(<ForgotPassword />);

        const alert = onlyAlert();
        expect(alert.textContent).toBe(
            'Kirim ulang kode tersedia dalam 43 detik.',
        );
        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
    });

    it('D-200, D-201: token reset tidak berlaku kembali ke lupa password dengan alert resetExpired', () => {
        state.flash = { resetExpired: true };
        render(<ForgotPassword />);

        const alert = onlyAlert();
        expect(alert.textContent).toBe(
            'Waktu membuat password baru sudah habis. Minta kode baru di bawah ini.',
        );
        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
    it('galat phone: aria-describedby galat lalu bantuan, bantuan tetap tampil', () => {
        state.errors = { phone: 'Galat uji.' };
        render(<ForgotPassword />);

        const field = document.getElementById('phone') as HTMLElement;

        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'phone-error phone-help',
        );
        expect(document.getElementById('phone-help')).not.toBeNull();
    });
});
