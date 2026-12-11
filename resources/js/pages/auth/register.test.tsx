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

import Register from '@/pages/auth/register';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `auth/register`) + teks D-59, TC-06 (isi halaman), AUTH-15 (persetujuan, dialog teks aktif),
// design/04-components/01-buttons-forms.md §5 (galat di bawah field + aria-describedby) dan D-58 (pesan konfirmasi password). Alur kirim, fokus ke field galat,
// Esc pada dialog, dan fokus keyboard diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({ props: { name: 'Klinik Gigi Dr. Edrizal' } }),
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

const consentText = {
    title: 'Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi',
    body: 'Dengan membuat akun, saya menyatakan bahwa:\n\n1. **Data yang diberikan.** Isi butir pertama.\n2. Isi butir kedua.',
    version: 1,
};

function renderPage() {
    return render(
        <Register passwordRules="minlength: 8;" consentText={consentText} />,
    );
}

beforeEach(() => {
    // Radix Checkbox memakai ResizeObserver, yang tidak ada di jsdom (06-testing-konvensi.md §Vitest).
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
    state.errors = {};
});
afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('auth/register (AUTH-01, AUTH-15, D-59)', () => {
    it('TC-06, AUTH-01, D-59: judul, kerangka, field Nama/Nomor HP/Password/Ulangi password, bantuan contoh, tombol, dan link Masuk', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Daftar akun',
        );
        expect(Register.layout).toEqual({
            title: 'Daftar akun',
            description: 'Isi data berikut untuk membuat akun pasien.',
        });

        expect(screen.getByLabelText('Nama lengkap')).not.toBeNull();
        expect(
            screen.getByLabelText('Nama lengkap').getAttribute('autocomplete'),
        ).toBe('name');

        const phone = screen.getByLabelText('Nomor HP');
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('tel');
        expect(phone.getAttribute('aria-describedby')).toBe('phone-help');
        expect(screen.getByText('Contoh: 0812 3456 7890')).not.toBeNull();

        expect(screen.getByText('Password')).not.toBeNull();
        expect(screen.getByText('Ulangi password')).not.toBeNull();
        for (const id of ['password', 'password_confirmation']) {
            expect(
                document.getElementById(id)?.getAttribute('autocomplete'),
            ).toBe('new-password');
        }

        expect(screen.getByText(/Sudah punya akun\?/)).not.toBeNull();
        expect(
            screen.getByRole('link', { name: 'Masuk' }).getAttribute('href'),
        ).toBe('/login');
        expect(document.querySelector('[role="alert"]')).toBeNull();
    });

    it('AUTH-15, D-59: kalimat persetujuan memuat judul teks dan nama aplikasi; tombol nonaktif dengan bantuan sampai dicentang', () => {
        renderPage();

        expect(
            screen.getByLabelText(
                'Saya telah membaca dan menyetujui Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi Klinik Gigi Dr. Edrizal.',
            ),
        ).not.toBeNull();

        const button = screen.getByRole('button', {
            name: 'Daftar akun',
        }) as HTMLButtonElement;
        expect(button.getAttribute('data-test')).toBe('register-user-button');
        expect(button.disabled).toBe(true);
        expect(
            screen.getByText('Centang persetujuan di atas untuk melanjutkan.'),
        ).not.toBeNull();

        fireEvent.click(screen.getByRole('checkbox'));

        expect(button.disabled).toBe(false);
        expect(
            screen.queryByText(
                'Centang persetujuan di atas untuk melanjutkan.',
            ),
        ).toBeNull();
    });

    it('AUTH-15, domains/01-auth-account/ui.md §3: "Baca selengkapnya" membuka dialog dengan judul, versi, isi bernomor, dan tombol Kembali', () => {
        renderPage();

        expect(screen.queryByRole('dialog')).toBeNull();
        fireEvent.click(
            screen.getByRole('button', { name: 'Baca selengkapnya' }),
        );

        const dialog = screen.getByRole('dialog');
        expect(dialog.textContent).toContain(consentText.title);
        expect(dialog.textContent).toContain('Versi 1');
        expect(dialog.querySelector('ol li strong')?.textContent).toBe(
            'Data yang diberikan.',
        );
        expect(dialog.querySelectorAll('ol li')).toHaveLength(2);
        expect(
            screen.getAllByRole('button', { name: 'Kembali' }).length,
        ).toBeGreaterThan(0);
        expect(dialog.querySelector('.sr-only')?.textContent).toBe('Tutup');
        // Membuka dialog tidak mencentang persetujuan.
        expect(
            document
                .getElementById('consent_accepted')
                ?.getAttribute('aria-checked'),
        ).toBe('false');
    });

    it('D-58, design/04-components/01-buttons-forms.md §5: konfirmasi password berbeda tampil di bawah field password, menandai field dan terhubung aria-describedby', () => {
        state.errors = { password: 'Konfirmasi password tidak sama.' };
        renderPage();

        const password = document.getElementById('password') as HTMLElement;
        const error = document.getElementById('password-error') as HTMLElement;

        expect(error.textContent).toBe('Konfirmasi password tidak sama.');
        expect(password.getAttribute('aria-invalid')).toBe('true');
        expect(password.getAttribute('aria-describedby')).toContain(
            'password-error',
        );
        expect(
            password.compareDocumentPosition(error) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            document.getElementById('phone')?.getAttribute('aria-invalid'),
        ).toBeNull();
    });

    it('TC-07, design/04-components/01-buttons-forms.md §5: nomor HP sudah dipakai tampil di bawah field Nomor HP bersama bantuan contoh', () => {
        state.errors = { phone: 'Nomor HP sudah dipakai.' };
        renderPage();

        const phone = document.getElementById('phone') as HTMLElement;

        expect(document.getElementById('phone-error')?.textContent).toBe(
            'Nomor HP sudah dipakai.',
        );
        expect(phone.getAttribute('aria-invalid')).toBe('true');
        expect(phone.getAttribute('aria-describedby')).toBe(
            'phone-error phone-help',
        );
        expect(document.getElementById('password-error')).toBeNull();
    });
});
