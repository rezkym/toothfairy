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

import { BranchSheet } from '@/components/branches/branch-sheet';
import type { Branch } from '@/components/branches/branch-sheet';

const formState = vi.hoisted(() => ({ errors: {} as Record<string, string> }));

vi.mock('@inertiajs/react', () => ({
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: formState.errors })}</form>
    ),
}));

const BRANCH: Branch = {
    id: 4,
    name: 'Cabang Alpha',
    address: 'Jl. Alpha 1',
    timezone: 'Asia/Jakarta',
    is_active: true,
    can_manage_opening_hours: false,
    contact_phone: '0751 123456',
};

beforeEach(() => {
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
    formState.errors = {};
    cleanup();
    vi.unstubAllGlobals();
});

function renderSheet(props: { limited?: boolean } = {}) {
    return render(
        <BranchSheet
            branch={BRANCH}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            {...props}
        />,
    );
}

// Harapan: P2 (D-244) dan D-242 butir 3a: Admin cabang hanya mengubah NAMA, ALAMAT, dan NOMOR KONTAK; zona waktu dan status tidak menjadi
// isian (tidak terkirim) melainkan teks baca-saja dengan kalimat penjelas; Superadmin/pemegang izin non-Admin: form lengkap.
describe('BranchSheet mode terbatas (Admin cabang, P2)', () => {
    it('terbatas: hanya nama, alamat, dan nomor kontak sebagai isian; zona waktu dan status tampil sebagai teks baca-saja dengan penjelasan', () => {
        renderSheet({ limited: true });

        expect(document.querySelector('[name="name"]')).not.toBeNull();
        expect(document.querySelector('[name="address"]')).not.toBeNull();
        expect(document.querySelector('[name="timezone"]')).toBeNull();
        expect(document.querySelector('[name="is_active"]')).toBeNull();
        expect(screen.queryByLabelText(/Cabang aktif/)).toBeNull();
        expect(
            screen.getByText(
                'Zona waktu dan status cabang hanya dapat diubah Superadmin.',
            ),
        ).not.toBeNull();
        expect(screen.getByText('Asia/Jakarta')).not.toBeNull();
        expect(screen.getByText('Aktif')).not.toBeNull();
    });

    it('tidak terbatas: isian zona waktu dan status seperti sebelumnya', () => {
        renderSheet();

        expect(document.querySelector('[name="timezone"]')).not.toBeNull();
        expect(document.querySelector('[name="is_active"]')).not.toBeNull();
        expect(
            screen.queryByText(
                'Zona waktu dan status cabang hanya dapat diubah Superadmin.',
            ),
        ).toBeNull();
    });
});

function renderAddSheet() {
    return render(
        <BranchSheet
            branch={null}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function hiddenValue(name: string): string | undefined {
    return document.querySelector<HTMLInputElement>(`[name="${name}"]`)?.value;
}

// Harapan dipindah dari Browser (D-402): SCHED-01, D-77 — sheet tambah: judul, label, bawaan WIB, Simpan + Kembali.
describe('BranchSheet mode tambah (SCHED-01, D-77)', () => {
    it('SCHED-01, D-77: sheet tambah berisi judul, label field, bawaan Asia/Jakarta, dan tombol Simpan + Kembali', () => {
        renderAddSheet();

        expect(
            document.querySelector('[data-slot="sheet-title"]')?.textContent,
        ).toBe('Tambah cabang');
        expect(document.querySelector('label[for="name"]')?.textContent).toBe(
            'Nama cabang',
        );
        expect(
            document.querySelector('label[for="address"]')?.textContent,
        ).toBe('Alamat (opsional)');
        expect(
            document.querySelector('label[for="timezone"]')?.textContent,
        ).toBe('Zona waktu (opsional)');
        expect(document.querySelector('#timezone')?.textContent).toContain(
            'WIB — Asia/Jakarta',
        );
        expect(
            document.querySelector('label[for="is_active"]')?.textContent,
        ).toBe('Cabang aktif');
        expect(
            document.querySelector('#is_active')?.getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            document.querySelector('[data-test="save-branch-button"]')
                ?.textContent,
        ).toBe('Simpan');
        expect(
            document.querySelector('[data-test="cancel-branch-button"]')
                ?.textContent,
        ).toBe('Kembali');
        expect(
            document.querySelector('[role="dialog"] button .sr-only')
                ?.textContent,
        ).toBe('Tutup');
    });

    it('SCHED-01, D-77: zona waktu dipilih dari tiga zona Indonesia dan nilai terpilih dikirim', () => {
        renderAddSheet();

        fireEvent.keyDown(document.querySelector('#timezone') as HTMLElement, {
            key: 'Enter',
        });

        expect(
            screen.getAllByRole('option').map((option) => option.textContent),
        ).toEqual([
            'WIB — Asia/Jakarta',
            'WITA — Asia/Makassar',
            'WIT — Asia/Jayapura',
        ]);

        fireEvent.click(screen.getByRole('option', { name: /WIT —/ }));

        expect(hiddenValue('timezone')).toBe('Asia/Jayapura');
    });
});

describe('BranchSheet mode ubah (OPS-07, D-77)', () => {
    it('OPS-07, D-77: kotak centang Cabang aktif mengirim 0 saat dimatikan dan 1 saat dihidupkan kembali', () => {
        renderSheet();
        const checkbox = document.querySelector('#is_active') as HTMLElement;

        expect(hiddenValue('is_active')).toBe('1');
        fireEvent.click(checkbox);
        expect(checkbox.getAttribute('aria-checked')).toBe('false');
        expect(hiddenValue('is_active')).toBe('0');
        fireEvent.click(checkbox);
        expect(checkbox.getAttribute('aria-checked')).toBe('true');
        expect(hiddenValue('is_active')).toBe('1');
    });

    it('OPS-07, D-497, D-608: zona lama di luar tiga zona Indonesia tidak ditawarkan', () => {
        render(
            <BranchSheet
                branch={{ ...BRANCH, timezone: 'Europe/London' }}
                open
                onOpenChange={() => {}}
                onCloseAutoFocus={() => {}}
            />,
        );

        fireEvent.keyDown(document.querySelector('#timezone') as HTMLElement, {
            key: 'Enter',
        });
        expect(
            screen.getAllByRole('option').map((option) => option.textContent),
        ).toEqual([
            'WIB — Asia/Jakarta',
            'WITA — Asia/Makassar',
            'WIT — Asia/Jayapura',
        ]);

        fireEvent.click(screen.getByRole('option', { name: /WITA —/ }));
        expect(hiddenValue('timezone')).toBe('Asia/Makassar');
    });
});

// PK-44.7, D-611 (domains/02-access-organization/ui.md §4): "Nomor kontak cabang" opsional, ada di mode penuh, terbatas
// (Admin cabang mengisi cabangnya sendiri), dan tambah; di mode tambah kosong.
describe('BranchSheet Nomor kontak cabang (PK-44.7)', () => {
    it.each([
        ['penuh', {}],
        ['terbatas (Admin cabang)', { limited: true }],
    ])(
        'PK-44.7: mode %s menampilkan isian berlabel opsional dengan nilai awal dan bantuan',
        (_mode, props) => {
            renderSheet(props);
            const field = document.querySelector<HTMLInputElement>(
                '[name="contact_phone"]',
            );

            expect(field?.value).toBe('0751 123456');
            expect(
                document.querySelector('label[for="contact_phone"]')
                    ?.textContent,
            ).toBe('Nomor kontak cabang (opsional)');
            expect(
                document.querySelector('#contact_phone-help')?.textContent,
            ).toBe(
                'Kosongkan bila cabang tidak punya nomor sendiri. Contoh: 0751 123456.',
            );
            expect(field?.getAttribute('aria-describedby')).toBe(
                'contact_phone-help',
            );
        },
    );

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: bila ada galat dan bantuan, urutan deskripsi adalah galat lalu bantuan.
    it('design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: nomor kontak bergalat menunjuk galat lalu bantuan lewat aria-describedby', () => {
        formState.errors = {
            contact_phone: 'Nomor kontak cabang tidak valid.',
        };
        renderSheet();

        expect(
            document
                .querySelector('[name="contact_phone"]')
                ?.getAttribute('aria-describedby'),
        ).toBe('contact_phone-error contact_phone-help');
    });

    it('PK-44.7: nilai null tampil sebagai isian kosong dan mode tambah kosong', () => {
        render(
            <BranchSheet
                branch={{ ...BRANCH, contact_phone: null }}
                open
                onOpenChange={() => {}}
                onCloseAutoFocus={() => {}}
            />,
        );

        expect(hiddenValue('contact_phone')).toBe('');

        cleanup();
        renderAddSheet();

        expect(hiddenValue('contact_phone')).toBe('');
        expect(
            document.querySelector('label[for="contact_phone"]')?.textContent,
        ).toBe('Nomor kontak cabang (opsional)');
    });
});
