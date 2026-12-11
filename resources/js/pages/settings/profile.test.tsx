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

import Profile from '@/pages/settings/profile';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `settings/profile`), D-66/D-67 (props dan teks), D-69 (tombol "Ubah nomor HP"), D-282 (format tampil nomor).
// Alur ubah nama dan perpindahan halaman diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    name: 'Budi Santoso',
    phone: '6281234567891',
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({
        props: { auth: { user: { name: state.name, phone: state.phone } } },
    }),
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
    state.name = 'Budi Santoso';
    state.phone = '6281234567891';
});
afterEach(() => cleanup());

describe('settings/profile (AUTH-14, D-66, D-67, D-69)', () => {
    it('D-67: judul tab, h1, dan field Nama lengkap terisi dari akun sesi', () => {
        render(<Profile />);

        expect(document.querySelector('title')?.textContent).toBe('Profil');
        expect(
            screen.getByRole('heading', { level: 1, name: 'Profil' }),
        ).not.toBeNull();
        expect(screen.getByText('Perbarui nama Anda.')).not.toBeNull();

        const name = screen.getByLabelText('Nama lengkap') as HTMLInputElement;
        expect(name.value).toBe('Budi Santoso');
        expect(name.getAttribute('autocomplete')).toBe('name');
        expect(name.hasAttribute('required')).toBe(true);
        expect(name.getAttribute('aria-invalid')).toBeNull();
    });

    it('AUTH-14, D-68, D-282: nomor HP tampil hanya-baca dengan format 0812 3456 7891 dan ada tombol "Ubah nomor HP" ke form', () => {
        render(<Profile />);

        const phone = screen.getByLabelText('Nomor HP') as HTMLInputElement;
        expect(phone.value).toBe('0812 3456 7891');
        expect(phone.readOnly).toBe(true);

        const change = document.querySelector(
            '[data-test="change-phone-button"]',
        );
        expect(change?.textContent).toBe('Ubah nomor HP');
        expect(change?.getAttribute('href')).toBe('/settings/phone');
    });

    it('D-66, design/04-components/01-buttons-forms.md §5: galat nama tampil di bawah field dan menandai field', () => {
        state.errors = { name: 'Nama wajib diisi.' };
        render(<Profile />);

        const name = document.getElementById('name') as HTMLElement;
        expect(document.getElementById('name-error')?.textContent).toBe(
            'Nama wajib diisi.',
        );
        expect(name.getAttribute('aria-invalid')).toBe('true');
        expect(name.getAttribute('aria-describedby')).toBe('name-error');
    });

    it('DL-01 (05-code-style.md §6, 08-roadmap-status.md §Yang ditunda): halaman profil tidak menampilkan aksi hapus akun', () => {
        render(<Profile />);

        expect(screen.queryByText(/Delete account/i)).toBeNull();
        expect(screen.queryByText(/hapus akun/i)).toBeNull();
        expect(
            document.querySelector('[data-test="delete-user-button"]'),
        ).toBeNull();
    });

    it('D-29, DL-20: halaman profil tidak punya field email karena kolom users.email sudah dihapus', () => {
        render(<Profile />);

        expect(document.querySelector('input[name="email"]')).toBeNull();
        expect(screen.queryByText(/Email address/i)).toBeNull();
        expect(
            document.querySelector('[data-test="update-profile-button"]')
                ?.textContent,
        ).toBe('Simpan');
    });
});
