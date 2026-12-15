import { act, cleanup, render, screen } from '@testing-library/react';
import { useSyncExternalStore, type ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import ResetPassword from '@/pages/auth/reset-password';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `auth/reset-password`) dan D-201 (h1 "Buat password baru" tanpa deskripsi, label, bantuan
// "Minimal {n} karakter." dari `passwordRules`), design/04-components/01-buttons-forms.md §3, §5 (field, galat di bawah field). Kerangka diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    listeners: new Set<() => void>(),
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
    }) => {
        const errors = useSyncExternalStore(
            (listener) => {
                state.listeners.add(listener);

                return () => state.listeners.delete(listener);
            },
            () => state.errors,
        );

        return (
            <form action={action} data-method={method} className={className}>
                {children({ processing: false, errors })}
            </form>
        );
    },
}));

beforeEach(() => {
    state.errors = {};
});
afterEach(() => cleanup());

describe('auth/reset-password (AUTH-10, D-200, D-201)', () => {
    it('D-592, D-593, domains/01-auth-account/ui.md §5: batas per menit menampilkan peringatan di atas kedua isian tanpa meminta kode baru', () => {
        const message =
            'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 43 detik.';
        state.errors = { throttle: message };
        render(<ResetPassword passwordRules="minlength: 8;" />);

        const alert = screen.getByRole('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.textContent).toBe(message);
        for (const label of ['Password baru', 'Ulangi password']) {
            const field = screen.getByLabelText(label);
            expect(alert.compareDocumentPosition(field)).toBe(
                Node.DOCUMENT_POSITION_FOLLOWING,
            );
            expect(field.closest('form')).not.toBeNull();
        }
        expect(
            screen.getByRole('button', { name: 'Simpan password' }),
        ).not.toBeNull();
        expect(screen.queryByText('Minta kode baru')).toBeNull();
    });

    it('D-593, domains/01-auth-account/ui.md §5: angka detik di peringatan batas per menit berjalan mundur tiap detik, kalimat tetap persis, hilang di 0, form tetap ada', () => {
        vi.useFakeTimers();
        const sentence = (seconds: number) =>
            `Terlalu banyak percobaan membuat password baru. Coba lagi dalam ${seconds} detik.`;
        state.errors = { throttle: sentence(3) };
        render(<ResetPassword passwordRules="minlength: 8;" />);

        const formKept = () => {
            for (const label of ['Password baru', 'Ulangi password']) {
                expect(
                    screen.getByLabelText(label).closest('form'),
                ).not.toBeNull();
            }
            expect(
                screen.getByRole('button', { name: 'Simpan password' }),
            ).not.toBeNull();
        };

        expect(screen.getByRole('status').textContent).toBe(sentence(3));
        formKept();
        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(screen.getByRole('status').textContent).toBe(sentence(2));
        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(screen.getByRole('status').textContent).toBe(sentence(1));
        formKept();
        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
        formKept();
        vi.useRealTimers();
    });

    it('D-593: "60 detik." satu rangkaian tanpa pecah baris dan tanpa mengubah teks', () => {
        state.errors = {
            throttle:
                'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 60 detik.',
        };
        render(<ResetPassword passwordRules="minlength: 8;" />);

        const nowrap = document.querySelector(
            '[data-slot="alert"] .whitespace-nowrap',
        );
        expect(nowrap?.textContent).toBe('60 detik.');
    });

    it('D-593: kalimat baru dari server memulai hitungan dari angka barunya', () => {
        vi.useFakeTimers();
        state.errors = {
            throttle:
                'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 5 detik.',
        };
        render(<ResetPassword passwordRules="minlength: 8;" />);
        act(() => {
            vi.advanceTimersByTime(2000);
        });
        expect(screen.getByRole('status').textContent).toContain(
            'dalam 3 detik',
        );

        act(() => {
            state.errors = {
                throttle:
                    'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 41 detik.',
            };
            state.listeners.forEach((listener) => listener());
        });
        expect(screen.getByRole('status').textContent).toContain(
            'dalam 41 detik',
        );
        vi.useRealTimers();
    });

    it('D-593, design/06-accessibility.md: isi peringatan satu paragraf yang diumumkan sekali lewat role status, hanya span angka yang aria-live off', () => {
        const message =
            'Terlalu banyak percobaan membuat password baru. Coba lagi dalam 43 detik.';
        state.errors = { throttle: message };
        render(<ResetPassword passwordRules="minlength: 8;" />);

        const description = document.querySelector(
            '[data-slot="alert-description"]',
        );
        expect(description?.hasAttribute('aria-live')).toBe(false);
        expect(description?.children).toHaveLength(1);
        expect(description?.children[0].tagName).toBe('P');
        const nowrap = description?.querySelector('.whitespace-nowrap');
        expect(nowrap?.getAttribute('aria-live')).toBe('off');
        expect(description?.textContent).toBe(message);
    });

    it('D-593: kalimat tanpa angka tetap tampil apa adanya tanpa hitung mundur', () => {
        state.errors = { throttle: 'Terlalu banyak percobaan.' };
        render(<ResetPassword passwordRules="minlength: 8;" />);

        expect(screen.getByRole('status').textContent).toBe(
            'Terlalu banyak percobaan.',
        );
    });

    it('AUTH-10, D-200, domains/01-auth-account/ui.md §3: halaman password baru berisi dua field, bantuan minimal 8 karakter, dan tombol Simpan password', () => {
        render(<ResetPassword passwordRules="minlength: 8;" />);

        expect(document.querySelector('title')?.textContent).toBe(
            'Buat password baru',
        );
        expect(ResetPassword.layout).toEqual({ title: 'Buat password baru' });

        const password = document.getElementById('password') as HTMLElement;
        expect(screen.getByText('Password baru')).not.toBeNull();
        expect(screen.getByText('Ulangi password')).not.toBeNull();
        expect(document.getElementById('password-help')?.textContent).toBe(
            'Minimal 8 karakter.',
        );
        expect(password.getAttribute('autocomplete')).toBe('new-password');
        expect(password.getAttribute('passwordrules')).toBe('minlength: 8;');
        expect(password.getAttribute('aria-describedby')).toBe('password-help');
        expect(
            document
                .getElementById('password_confirmation')
                ?.getAttribute('autocomplete'),
        ).toBe('new-password');
        expect(
            screen
                .getByRole('button', { name: 'Simpan password' })
                .getAttribute('data-test'),
        ).toBe('reset-password-button');
        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            1,
        );
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
    it('galat password: aria-describedby galat lalu bantuan, bantuan tetap tampil', () => {
        state.errors = { password: 'Galat uji.' };
        render(<ResetPassword passwordRules="minlength: 8;" />);

        const field = document.getElementById('password') as HTMLElement;

        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'password-error password-help',
        );
        expect(document.getElementById('password-help')).not.toBeNull();
    });
});
