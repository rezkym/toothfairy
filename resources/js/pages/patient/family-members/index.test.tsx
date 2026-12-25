import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { FamilyMember } from '@/components/family-members/family-member-sheets';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import FamilyMembers from '@/pages/patient/family-members/index';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: {} })}</form>
    ),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

// Sheet (Radix Dialog) memakai `useIsPhone` (matchMedia) dan pengukuran (ResizeObserver); jsdom tidak menyediakannya.
beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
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

/**
 * Isi halaman `patient/family-members/index` dibuktikan di sini, bukan di Browser [D-402]. Harapan dari domains/01-auth-account/ui.md §2 (teks D-71),
 * daftar baris design/04-components/03-tables-lists.md §Daftar baris dan ringkasan, sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3, kontrak D-70, format tanggal design/05-ux-writing.md §15.1.
 */
const RELATIONSHIPS = [
    { value: 'child', label: 'Anak' },
    { value: 'other', label: 'Lainnya' },
];
const GENDERS = [
    { value: 'male', label: 'Laki-laki' },
    { value: 'female', label: 'Perempuan' },
];

function member(overrides: Partial<FamilyMember> = {}): FamilyMember {
    return {
        id: 1,
        name: 'Siti Aminah',
        medical_record_number: 'RM-2026-00001',
        relationship_to_account: 'self',
        relationship_label: 'Diri sendiri',
        nik: null,
        birth_date: null,
        gender: null,
        gender_label: null,
        address: null,
        ...overrides,
    };
}

const BUDI = member({
    id: 2,
    name: 'Budi Santoso',
    medical_record_number: 'RM-2026-00002',
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    nik: '0012345678901234',
    birth_date: '2010-06-08',
    gender: 'male',
    gender_label: 'Laki-laki',
    address: 'Alamat lama',
});

function renderPage(familyMembers: FamilyMember[]) {
    return render(
        <FamilyMembers
            familyMembers={familyMembers}
            familyRelationships={RELATIONSHIPS}
            genders={GENDERS}
        />,
    );
}

const ONLY_SELF_SENTENCE =
    'Tambahkan anggota keluarga agar bisa didaftarkan dari akun ini.';

describe('patient/family-members/index (domains/01-auth-account/ui.md §2, D-71)', () => {
    it('AUTH-16, D-71: h1, judul halaman, tombol utama, dan baris diri sendiri', () => {
        renderPage([member()]);

        expect(document.querySelector('title')!.textContent).toBe(
            'Anggota keluarga',
        );
        expect(document.querySelector('h1')!.textContent).toBe(
            'Anggota keluarga',
        );
        expect(
            document.querySelector('[data-test="add-family-member-button"]')!
                .textContent,
        ).toBe('Tambah anggota');

        const row = document.querySelector<HTMLElement>(
            '[data-test="family-member-1"]',
        )!;
        expect(row.textContent).toContain('Siti Aminah');
        expect(row.textContent).toContain('Diri sendiri');
        expect(row.textContent).toContain('SA');
        expect(row.querySelector('[data-slot="badge"]')!.textContent).toBe(
            'RM-2026-00001',
        );
        expect(row.textContent).not.toContain('Lahir');
    });

    it('AUTH-16, domains/01-auth-account/ui.md §4: hanya diri sendiri menampilkan kalimat state kosong', () => {
        renderPage([member()]);

        expect(screen.getByText(ONLY_SELF_SENTENCE)).not.toBeNull();
    });

    it('AUTH-16, domains/01-auth-account/ui.md §2: anggota tampil dengan label hubungan server dan tanggal lahir ringkas, tanpa state kosong', () => {
        renderPage([member(), BUDI]);

        const row = document.querySelector<HTMLElement>(
            '[data-test="family-member-2"]',
        )!;
        expect(row.textContent).toContain('Budi Santoso');
        expect(row.textContent).toContain('Anak');
        expect(row.textContent).toContain('Lahir 8 Jun 2010');
        expect(row.textContent).toContain('RM-2026-00002');
        expect(screen.queryByText(ONLY_SELF_SENTENCE)).toBeNull();
    });

    it('AUTH-16, D-71: sheet tambah berisi judul, field opsional bertanda, dan tombol Simpan + Kembali', () => {
        renderPage([member()]);

        fireEvent.click(
            document.querySelector('[data-test="add-family-member-button"]')!,
        );

        const dialog = screen.getByRole('dialog');
        expect(dialog.textContent).toContain('Tambah anggota keluarga');

        const label = (field: string) =>
            document.querySelector(`label[for="${field}"]`)!.textContent;
        expect(label('name')).toBe('Nama lengkap');
        expect(label('name')).not.toContain('(opsional)');
        expect(label('relationship_to_account')).toBe(
            'Hubungan keluarga (opsional)',
        );
        expect(label('nik')).toBe('NIK (opsional)');
        expect(label('birth_date')).toBe('Tanggal lahir (opsional)');
        expect(label('gender')).toBe('Jenis kelamin (opsional)');
        expect(label('address')).toBe('Alamat (opsional)');
        const birth = document.querySelector('#birth_date')!;
        expect(birth.tagName).toBe('BUTTON');
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(birth.textContent).toBe('Pilih tanggal');
        expect(
            (
                document.querySelector(
                    'input[name="birth_date"]',
                ) as HTMLInputElement
            ).value,
        ).toBe('');
        expect(
            document.querySelector('[data-test="save-family-member-button"]')!
                .textContent,
        ).toBe('Simpan');
        expect(
            document.querySelector('[data-test="cancel-family-member-button"]')!
                .textContent,
        ).toBe('Kembali');
        expect(dialog.querySelector('button .sr-only')!.textContent).toBe(
            'Tutup',
        );
    });

    it('AUTH-18, D-71: menu baris membuka sheet "Lengkapi identitas {nama}" berisi nilai saat ini', () => {
        renderPage([member(), BUDI]);

        const menu = document.querySelector<HTMLElement>(
            '[data-test="family-member-menu-2"]',
        )!;
        expect(menu.getAttribute('aria-label')).toBe('Menu Budi Santoso');

        // Radix DropdownMenu dibuka lewat pointerdown (06-testing-konvensi.md §Vitest Data Table untuk pola Radix di jsdom).
        fireEvent.pointerDown(menu, { button: 0, ctrlKey: false });
        fireEvent.click(screen.getByText('Lengkapi identitas'));

        const dialog = screen.getByRole('dialog');
        expect(dialog.textContent).toContain('Lengkapi identitas Budi Santoso');
        expect(dialog.textContent).toContain('RM-2026-00002');
        expect(document.querySelector('#name')).toBeNull();

        const label = (field: string) =>
            document.querySelector(`label[for="${field}"]`)!.textContent;
        expect(label('nik')).toBe('NIK (opsional)');
        expect(label('birth_date')).toBe('Tanggal lahir (opsional)');
        expect(label('gender')).toBe('Jenis kelamin (opsional)');
        expect(label('address')).toBe('Alamat (opsional)');
        expect((document.querySelector('#nik') as HTMLInputElement).value).toBe(
            '0012345678901234',
        );
        expect(
            (
                document.querySelector(
                    'input[name="birth_date"]',
                ) as HTMLInputElement
            ).value,
        ).toBe('2010-06-08');
        expect(document.querySelector('#birth_date')!.textContent).toBe(
            '8 Jun 2010',
        );
        expect(document.querySelector('#gender')!.textContent).toContain(
            'Laki-laki',
        );
        expect(
            (document.querySelector('#address') as HTMLInputElement).value,
        ).toBe('Alamat lama');
        expect(
            document.querySelector('[data-test="save-identity-button"]')!
                .textContent,
        ).toBe('Simpan');
        expect(
            document.querySelector('[data-test="cancel-identity-button"]')!
                .textContent,
        ).toBe('Kembali');
    });
});
