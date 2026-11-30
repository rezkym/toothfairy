import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { AdminUser } from '@/components/admin/user-options';
import { UserTable } from '@/components/admin/user-table';
import { singlePage } from '@/components/paginated';
import { expectEmptyTable } from '@/components/ui/empty-table-expectation';

// D-285/D-289: Data Table membaca `usePage().url` dan memakai `router.get`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/users',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// Harapan: D-220 (1) + D-221 (e): item menu baris mengikuti tiga flag server — "Ubah role dan izin" (`can_update_access`),
// "Reset password" (`can_reset_password`, kini bukan lagi selalu tampil), "Nonaktifkan"/"Aktifkan kembali"
// (`can_update_status`); tombol menu "Menu {nama}" hanya dirender bila salah satu flag true (tanpa teks atau badge baru).
function user(overrides: Partial<AdminUser> = {}): AdminUser {
    return {
        id: 7,
        name: 'Citra Petugas',
        phone: '6281234567890',
        roles: [{ name: 'assistant', label: 'Asisten' }],
        permissions: [],
        branches: [],
        account_status: 'active',
        account_status_label: 'Aktif',
        last_login_at: null,
        can_update_access: true,
        can_update_status: true,
        can_reset_password: true,
        can_change_phone: false,
        ...overrides,
    };
}

function renderTable(users: AdminUser[]) {
    return render(
        <UserTable
            emptyState={null}
            users={singlePage(users)}
            onEditAccess={vi.fn()}
            onResetPassword={vi.fn()}
            onToggleStatus={vi.fn()}
            onChangePhone={vi.fn()}
        />,
    );
}

function openMenu(name: string): string[] {
    fireEvent.keyDown(screen.getByRole('button', { name }), { key: 'Enter' });

    return screen
        .getAllByRole('menuitem')
        .map((item) => item.textContent ?? '');
}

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

afterEach(cleanup);

describe('UserTable menu baris (D-220 1)', () => {
    it('semua flag true: tiga item berurutan Ubah role dan izin, Reset password, Nonaktifkan', () => {
        renderTable([user()]);

        expect(openMenu('Menu Citra Petugas')).toEqual([
            'Ubah role dan izin',
            'Reset password',
            'Nonaktifkan',
        ]);
    });

    it('akun nonaktif: item terakhir "Aktifkan kembali"', () => {
        renderTable([
            user({
                account_status: 'inactive',
                account_status_label: 'Nonaktif',
            }),
        ]);

        expect(openMenu('Menu Citra Petugas')).toEqual([
            'Ubah role dan izin',
            'Reset password',
            'Aktifkan kembali',
        ]);
    });

    it('pelaku Admin (can_update_access false): hanya Reset password dan Nonaktifkan', () => {
        renderTable([user({ can_update_access: false })]);

        expect(openMenu('Menu Citra Petugas')).toEqual([
            'Reset password',
            'Nonaktifkan',
        ]);
    });

    it('can_reset_password false menyembunyikan "Reset password" walau flag lain true', () => {
        renderTable([user({ can_reset_password: false })]);

        expect(openMenu('Menu Citra Petugas')).toEqual([
            'Ubah role dan izin',
            'Nonaktifkan',
        ]);
    });

    it('semua flag false (mis. baris Superadmin bagi Admin, atau akun sendiri): tidak ada tombol menu', () => {
        renderTable([
            user({
                id: 8,
                name: 'Rina Superadmin',
                can_update_access: false,
                can_update_status: false,
                can_reset_password: false,
            }),
            user({
                id: 1,
                name: 'Saya Sendiri',
                can_update_access: false,
                can_update_status: false,
                can_reset_password: false,
            }),
        ]);

        expect(screen.queryByRole('button', { name: /^Menu / })).toBeNull();
        expect(screen.getByText('Rina Superadmin')).toBeTruthy();
    });

    it('tombol menu tampil hanya di baris yang punya minimal satu aksi', () => {
        renderTable([
            user({ id: 7, name: 'Citra Petugas' }),
            user({
                id: 8,
                name: 'Rina Superadmin',
                can_update_access: false,
                can_update_status: false,
                can_reset_password: false,
            }),
        ]);

        expect(
            screen.getByRole('button', { name: 'Menu Citra Petugas' }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'Menu Rina Superadmin' }),
        ).toBeNull();
    });
});

describe('UserTable memakai komponen tabel bersama (D-255)', () => {
    it('tabel dan kepala kolom berasal dari ui/table; kepala berskop kolom', () => {
        renderTable([user()]);

        const table = screen.getByRole('table');

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(
            table.querySelectorAll('th[data-slot="table-head"][scope="col"]')
                .length,
        ).toBe(6);
        expect(table.querySelector('tbody tr')?.getAttribute('data-slot')).toBe(
            'table-row',
        );
    });
});

describe('UserTable kosong tetap berbentuk tabel (D-273)', () => {
    it('judul enam kolom tetap ada dan satu baris isi memuat pesan halaman', () => {
        render(
            <UserTable
                users={singlePage([])}
                emptyState={<p data-test="user-empty">Belum ada pengguna.</p>}
                onEditAccess={vi.fn()}
                onResetPassword={vi.fn()}
                onToggleStatus={vi.fn()}
                onChangePhone={vi.fn()}
            />,
        );

        expectEmptyTable(
            screen.getByRole('table'),
            6,
            'user-empty',
            'Belum ada pengguna.',
        );
    });
});
