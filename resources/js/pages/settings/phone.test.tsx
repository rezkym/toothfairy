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

import Phone from '@/pages/settings/phone';

// Harapan dari domains/01-auth-account/ui.md §1, §3 (alur ubah nomor HP, teks D-69), D-68 (kontrak PATCH `phone`, error key `phone`), D-282 (format tampil
// 0812 3456 7890), design/04-components/01-buttons-forms.md §5 (galat di bawah field + aria-describedby). Alur lengkap, fokus, dan keyboard diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    phone: '6281234567890',
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({ props: { auth: { user: { phone: state.phone } } } }),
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
    state.phone = '6281234567890';
});
afterEach(() => cleanup());

describe('settings/phone (AUTH-14, D-68, D-69)', () => {
    it('AUTH-14, D-69: form berisi judul tab, h1, nomor awal, bantuan contoh, tombol utama, dan link Batal', () => {
        render(<Phone />);

        expect(document.querySelector('title')?.textContent).toBe(
            'Ubah nomor HP',
        );
        expect(
            screen.getByRole('heading', { level: 1, name: 'Ubah nomor HP' }),
        ).not.toBeNull();
        expect(screen.getByText('Masukkan nomor HP baru Anda.')).not.toBeNull();

        const phone = screen.getByLabelText('Nomor HP') as HTMLInputElement;
        expect(phone.value).toBe('0812 3456 7890');
        expect(phone.getAttribute('type')).toBe('tel');
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('tel');
        expect(phone.hasAttribute('placeholder')).toBe(false);
        expect(phone.getAttribute('aria-describedby')).toBe('phone-help');
        expect(document.getElementById('phone-help')?.textContent).toBe(
            'Contoh: 0812 3456 7890',
        );

        expect(
            document.querySelector('[data-test="update-phone-button"]')
                ?.textContent,
        ).toBe('Simpan nomor HP');
        const cancel = document.querySelector(
            '[data-test="cancel-phone-button"]',
        );
        expect(cancel?.textContent).toBe('Batal');
        expect(cancel?.getAttribute('href')).toBe('/settings/profile');

        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(phone.getAttribute('aria-invalid')).toBeNull();
    });

    it('AUTH-14, D-49, design/04-components/01-buttons-forms.md §5: format salah menampilkan galat di bawah field dan menandai field', () => {
        state.errors = {
            phone: 'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
        };
        render(<Phone />);

        const phone = document.getElementById('phone') as HTMLElement;
        const error = document.getElementById('phone-error') as HTMLElement;

        expect(error.textContent).toBe(
            'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
        );
        expect(phone.getAttribute('aria-invalid')).toBe('true');
        expect(phone.getAttribute('aria-describedby')).toBe(
            'phone-error phone-help',
        );
        expect(
            phone.compareDocumentPosition(error) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('AUTH-14, D-68: nomor milik akun lain ditolak dengan galat di bawah field yang sama', () => {
        state.errors = { phone: 'Nomor HP sudah dipakai.' };
        render(<Phone />);

        const phone = document.getElementById('phone') as HTMLElement;

        expect(document.getElementById('phone-error')?.textContent).toBe(
            'Nomor HP sudah dipakai.',
        );
        expect(phone.getAttribute('aria-invalid')).toBe('true');
        expect(phone.getAttribute('aria-describedby')).toBe(
            'phone-error phone-help',
        );
    });
});
