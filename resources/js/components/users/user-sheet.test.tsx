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

import { UserSheet } from '@/components/users/user-sheet';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: state.errors })}</form>
    ),
}));

beforeEach(() => {
    state.errors = {};
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

function renderSheet() {
    return render(
        <UserSheet open onOpenChange={() => {}} onCloseAutoFocus={() => {}} />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

// Harapan dipindah dari Browser (D-402): ACCESS-08, D-81 (teks sheet "Tambah pengguna": judul, label, bantuan "Contoh: 0812 3456 7890",
// keterangan role Asisten, Simpan + Kembali, Tutup, tanpa password sementara, 04-security-privacy.md §Sandi awal bersama), design/04-components/01-buttons-forms.md §3, §5 dan design/04-components/05-overlays-feedback.md §2
// (galat di bawah field, `aria-invalid`, `aria-describedby` bantuan lalu galat, fokus ke field galat pertama).
describe('UserSheet "Tambah pengguna" (ACCESS-08, D-81)', () => {
    it('ACCESS-08, D-81: judul, label field, bantuan nomor HP, keterangan role Asisten, Simpan + Kembali, Tutup', () => {
        renderSheet();

        expect(text('[data-slot="sheet-title"]')).toBe('Tambah pengguna');
        expect(text('label[for="name"]')).toBe('Nama lengkap');
        expect(text('label[for="phone"]')).toBe('Nomor HP');
        expect(text('#phone-help')).toBe('Contoh: 0812 3456 7890');
        expect(
            document.querySelector('#phone')?.getAttribute('inputmode'),
        ).toBe('tel');
        expect(
            screen.getByText('Pengguna baru akan berperan sebagai Asisten.'),
        ).not.toBeNull();
        expect(text('[data-test="save-user-button"]')).toBe('Simpan');
        expect(text('[data-test="cancel-user-button"]')).toBe('Kembali');
        expect(text('[role="dialog"] button .sr-only')).toBe('Tutup');
    });

    it('04-security-privacy.md §Sandi awal bersama, D-81: sheet tidak memuat isian atau teks "Password"', () => {
        renderSheet();

        expect(text('[role="dialog"]')).not.toContain('Password');
        expect(document.querySelector('[name="password"]')).toBeNull();
    });

    it('design/04-components/01-buttons-forms.md §5: tanpa galat, field tidak ditandai invalid dan hanya menunjuk bantuan', () => {
        renderSheet();

        expect(
            document.querySelector('#name')?.getAttribute('aria-invalid'),
        ).toBeNull();
        expect(
            document.querySelector('#phone')?.getAttribute('aria-describedby'),
        ).toBe('phone-help');
    });

    it('design/04-components/01-buttons-forms.md §5: galat tampil di bawah field, aria-invalid, aria-describedby (nomor HP: bantuan lalu galat), fokus ke field pertama', () => {
        state.errors = {
            name: 'Nama lengkap wajib diisi.',
            phone: 'Nomor HP wajib diisi.',
        };
        renderSheet();

        expect(text('#name-error')).toBe('Nama lengkap wajib diisi.');
        expect(text('#phone-error')).toBe('Nomor HP wajib diisi.');
        expect(
            document.querySelector('#name')?.getAttribute('aria-invalid'),
        ).toBe('true');
        expect(
            document.querySelector('#name')?.getAttribute('aria-describedby'),
        ).toBe('name-error');
        expect(
            document
                .querySelector('#phone')
                ?.getAttribute('aria-describedby')
                ?.split(' '),
        ).toEqual(['phone-help', 'phone-error']);
        expect(document.activeElement?.id).toBe('name');
    });

    it('design/04-components/01-buttons-forms.md §5: bila hanya nomor HP yang galat, fokus pindah ke Nomor HP (bukan field pertama)', () => {
        state.errors = { phone: 'Nomor HP wajib diisi.' };
        renderSheet();

        expect(document.activeElement?.id).toBe('phone');
    });
});
