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

import { DoctorSheet } from '@/components/doctors/doctor-sheet';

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

function renderSheet(branches = [{ id: 4, name: 'Cabang Aktif' }]) {
    return render(
        <DoctorSheet
            branches={branches}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

// Harapan dipindah dari Browser (D-402): SCHED-02, D-79 (teks sheet "Tambah dokter": judul, label, bantuan, daftar cabang aktif,
// Simpan + Kembali, Tutup, tanpa password sementara, 04-security-privacy.md §Sandi awal bersama) dan pesan "Belum ada cabang aktif" (D-78). Hanya cabang
// aktif yang dikirim sebagai pilihan: Feature `DoctorManagementTest` ("pilihan cabang kosong bila tidak ada cabang aktif").
describe('DoctorSheet "Tambah dokter" (SCHED-02, D-79)', () => {
    it('SCHED-02, D-79: judul, label field, bantuan, inputmode, daftar cabang, Simpan + Kembali, Tutup', () => {
        renderSheet();

        expect(text('[data-slot="sheet-title"]')).toBe('Tambah dokter');
        expect(text('label[for="name"]')).toBe('Nama lengkap');
        expect(text('label[for="phone"]')).toBe('Nomor HP');
        expect(text('#phone-help')).toBe('Contoh: 0812 3456 7890');
        expect(
            document.querySelector('#phone')?.getAttribute('inputmode'),
        ).toBe('tel');
        expect(text('label[for="display_name"]')).toBe('Nama tampil');
        expect(text('#display_name-help')).toBe(
            'Nama yang dilihat pasien, mis. drg. Heidi Mariska',
        );
        expect(text('label[for="speciality"]')).toBe('Spesialisasi (opsional)');
        expect(text('[role="dialog"] legend')).toBe('Cabang praktik');
        expect(text('[role="dialog"] fieldset')).toContain('Cabang Aktif');
        expect(
            document
                .querySelector('[data-test="branch-option-4"]')
                ?.getAttribute('aria-checked'),
        ).toBe('false');
        expect(text('[data-test="save-doctor-button"]')).toBe('Simpan');
        expect(text('[data-test="cancel-doctor-button"]')).toBe('Kembali');
        expect(text('[role="dialog"] button .sr-only')).toBe('Tutup');
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan tetap ada.
    it('aria-describedby: tanpa galat hanya bantuan; dengan galat galat lalu bantuan', () => {
        renderSheet();

        expect(
            document.querySelector('#phone')?.getAttribute('aria-describedby'),
        ).toBe('phone-help');
        expect(
            document
                .querySelector('#display_name')
                ?.getAttribute('aria-describedby'),
        ).toBe('display_name-help');

        cleanup();
        state.errors = {
            phone: 'Nomor HP tidak valid.',
            display_name: 'Nama tampil wajib diisi.',
        };
        renderSheet();

        expect(
            document.querySelector('#phone')?.getAttribute('aria-describedby'),
        ).toBe('phone-error phone-help');
        expect(
            document
                .querySelector('#display_name')
                ?.getAttribute('aria-describedby'),
        ).toBe('display_name-error display_name-help');
        expect(document.querySelector('#phone-help')).not.toBeNull();
        expect(document.querySelector('#display_name-help')).not.toBeNull();
    });

    it('SCHED-02, D-79: label Nama lengkap tanpa "(opsional)"', () => {
        renderSheet();

        expect(text('label[for="name"]')).not.toContain('(opsional)');
    });

    it('04-security-privacy.md §Sandi awal bersama, D-78: sheet tidak memuat isian atau teks "Password"', () => {
        renderSheet();

        expect(text('[role="dialog"]')).not.toContain('Password');
        expect(document.querySelector('[name="password"]')).toBeNull();
    });

    it('D-78: tanpa cabang aktif sheet menampilkan pesan dan tombol Simpan tetap ada', () => {
        renderSheet([]);

        expect(
            screen.getByText('Belum ada cabang aktif. Tambah cabang dulu.'),
        ).not.toBeNull();
        expect(text('[data-test="save-doctor-button"]')).toBe('Simpan');
    });
});
