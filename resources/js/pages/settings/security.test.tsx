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

import Security from '@/pages/settings/security';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `settings/security`) + teks D-67, D-66/D-73 (kontrak galat: current_password, password, throttle),
// DL-57 b4 (alert warning terkunci, di atas field), design/04-components/01-buttons-forms.md §5 (galat di bawah field + fokus ke field galat pertama).
// Alur kirim, keyboard, dan ukuran diuji lewat Browser; pesan galat dari server lewat Feature `SecurityUpdateTest`.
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
}));

beforeEach(() => {
    state.errors = {};
});
afterEach(() => cleanup());

function renderPage() {
    return render(<Security passwordRules="minlength: 8;" />);
}

describe('settings/security (AUTH-05, D-66, D-67, D-73)', () => {
    it('AUTH-05, domains/01-auth-account/ui.md §1: judul tab, h1, keterangan, tiga field password, dan tombol Simpan password', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe('Keamanan');
        expect(
            screen.getByRole('heading', { level: 1, name: 'Keamanan' }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Gunakan password yang panjang dan sulit ditebak.',
            ),
        ).not.toBeNull();

        expect(screen.getByText('Password saat ini')).not.toBeNull();
        expect(screen.getByText('Password baru')).not.toBeNull();
        expect(screen.getByText('Ulangi password')).not.toBeNull();

        const current = document.getElementById('current_password');
        const next = document.getElementById('password');
        const confirmation = document.getElementById('password_confirmation');
        expect(current?.getAttribute('autocomplete')).toBe('current-password');
        expect(next?.getAttribute('autocomplete')).toBe('new-password');
        expect(confirmation?.getAttribute('autocomplete')).toBe('new-password');
        expect(next?.getAttribute('passwordrules')).toBe('minlength: 8;');
        expect(confirmation?.getAttribute('passwordrules')).toBe(
            'minlength: 8;',
        );
        expect(
            document.querySelector('[data-test="update-password-button"]')
                ?.textContent,
        ).toBe('Simpan password');

        expect(
            screen.getAllByRole('button', { name: 'Tampilkan password' }),
        ).toHaveLength(3);
        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
    });

    it('AUTH-05, design/04-components/01-buttons-forms.md §5: password saat ini salah tampil di bawah field, menandai field, dan fokus pindah ke sana', () => {
        state.errors = { current_password: 'Password salah.' };
        renderPage();

        const field = document.getElementById(
            'current_password',
        ) as HTMLElement;
        const error = document.getElementById(
            'current_password-error',
        ) as HTMLElement;

        expect(error.textContent).toBe('Password salah.');
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'current_password-error',
        );
        expect(
            field.compareDocumentPosition(error) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(document.activeElement).toBe(field);
    });

    it('AUTH-05, D-62: password sementara ditolak dengan galat di bawah field Password baru dan fokus ke field itu', () => {
        state.errors = {
            password:
                'Buat password baru yang berbeda dari password sementara.',
        };
        renderPage();

        const field = document.getElementById('password') as HTMLElement;

        expect(document.getElementById('password-error')?.textContent).toBe(
            'Buat password baru yang berbeda dari password sementara.',
        );
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe('password-error');
        expect(document.activeElement).toBe(field);
        expect(
            document
                .getElementById('current_password')
                ?.getAttribute('aria-invalid'),
        ).toBeNull();
    });

    it('DL-57 (b4), D-73, design/04-components/02-cards-alerts-badges.md §3: terkunci menampilkan alert warning dengan sisa detik di atas field, bukan galat field', () => {
        state.errors = {
            throttle:
                'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.',
        };
        renderPage();

        const alert = document.querySelector(
            '[data-slot="alert"]',
        ) as HTMLElement;
        expect(alert.textContent).toBe(
            'Terlalu banyak percobaan mengganti password. Coba lagi dalam 43 detik.',
        );
        // Nada warning: role status (bukan alert) dan tepi warning.
        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(document.getElementById('current_password-error')).toBeNull();

        const field = document.getElementById(
            'current_password',
        ) as HTMLElement;
        expect(
            alert.compareDocumentPosition(field) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(field.getAttribute('aria-invalid')).toBeNull();
    });
});
