import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import ResetCode from '@/pages/auth/reset-code';

// Harapan dari domains/01-auth-account/ui.md §1, §4 (baris `auth/reset-code`) dan D-205 (teks, kode huruf besar tanpa spasi maksimal 8 karakter),
// D-204 (kontrak galat), D-37 (batas 5 percobaan per menit, alert warning), AUTH-14. Ukuran huruf 24px dan kerangka diuji
// lewat Browser.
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

describe('auth/reset-code (AUTH-14, D-36, D-205)', () => {
    it('AUTH-14, domains/01-auth-account/ui.md §4, D-205: halaman kode reset berisi deskripsi, Nomor HP, Kode reset dengan bantuan, dan satu tombol Lanjutkan', () => {
        render(<ResetCode />);

        expect(document.querySelector('title')?.textContent).toBe(
            'Masukkan kode reset',
        );
        expect(ResetCode.layout).toEqual({
            title: 'Masukkan kode reset',
            description: 'Masukkan kode reset yang diberikan petugas klinik.',
        });

        const phone = screen.getByLabelText('Nomor HP');
        expect(document.getElementById('phone-help')?.textContent).toBe(
            'Contoh: 0812 3456 7890',
        );
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('tel');

        const code = screen.getByLabelText('Kode reset');
        expect(document.getElementById('code-help')?.textContent).toBe(
            'Kode berlaku 15 menit dan hanya bisa dipakai sekali.',
        );
        expect(code.getAttribute('autocomplete')).toBe('one-time-code');
        expect(code.getAttribute('autocapitalize')).toBe('characters');
        expect(code.getAttribute('aria-describedby')).toBe('code-help');

        expect(
            screen
                .getByRole('button', { name: 'Lanjutkan' })
                .getAttribute('data-test'),
        ).toBe('verify-reset-code-button');
        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            1,
        );
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
    });

    it('domains/01-auth-account/backend.md §2, D-205: kode reset menjadi huruf besar otomatis tanpa spasi dan maksimal 8 karakter', () => {
        render(<ResetCode />);

        const code = screen.getByLabelText('Kode reset') as HTMLInputElement;
        fireEvent.change(code, { target: { value: 'k7m2 qx9p zz' } });

        expect(code.value).toBe('K7M2QX9P');
    });

    it('D-37, domains/01-auth-account/backend.md §7: lebih dari 5 percobaan per menit menampilkan alert warning batas percobaan dengan sisa detik', () => {
        state.errors = {
            throttle: 'Terlalu banyak percobaan. Coba lagi dalam 43 detik.',
        };
        render(<ResetCode />);

        const alert = onlyAlert();
        expect(alert.textContent).toBe(
            'Terlalu banyak percobaan. Coba lagi dalam 43 detik.',
        );
        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
    });

    it('D-204, D-205: kode tidak berlaku lagi saat password disimpan menampilkan alert warning resetExpired', () => {
        state.flash = { resetExpired: true };
        render(<ResetCode />);

        const alert = onlyAlert();
        expect(alert.textContent).toBe(
            'Waktu membuat password baru sudah habis. Minta kode baru ke petugas klinik.',
        );
        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
    it('galat phone: aria-describedby galat lalu bantuan, bantuan tetap tampil', () => {
        state.errors = { phone: 'Galat uji.' };
        render(<ResetCode />);

        const field = document.getElementById('phone') as HTMLElement;

        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'phone-error phone-help',
        );
        expect(document.getElementById('phone-help')).not.toBeNull();
    });
});
