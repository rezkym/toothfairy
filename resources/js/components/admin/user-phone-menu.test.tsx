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

// D-285/D-289: Data Table membaca `usePage().url` dan memakai `router.get`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/users',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// MT-T10.7-02 (jalur M11, D-248; D-237 butir 2): item menu baris "Ganti nomor HP" hanya bila `can_change_phone` (server:
// Superadmin + akun nonaktif + aturan sasaran D-220), setelah "Reset password" dan sebelum "Nonaktifkan/Aktifkan kembali".
function user(overrides: Partial<AdminUser> = {}): AdminUser {
    return {
        id: 7,
        name: 'Budi Pasien',
        phone: '6281234567890',
        roles: [{ name: 'patient', label: 'Pasien' }],
        permissions: [],
        branches: [],
        account_status: 'inactive',
        account_status_label: 'Nonaktif',
        last_login_at: null,
        can_update_access: true,
        can_update_status: true,
        can_reset_password: true,
        can_change_phone: true,
        ...overrides,
    };
}

const onChangePhone = vi.fn();

function renderTable(users: AdminUser[]) {
    return render(
        <UserTable
            emptyState={null}
            users={singlePage(users)}
            onEditAccess={vi.fn()}
            onResetPassword={vi.fn()}
            onToggleStatus={vi.fn()}
            onChangePhone={onChangePhone}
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

afterEach(() => {
    cleanup();
    onChangePhone.mockReset();
    vi.unstubAllGlobals();
});

describe('UserTable menu "Ganti nomor HP" (D-237 butir 2)', () => {
    it('can_change_phone true: item setelah "Reset password" dan sebelum "Aktifkan kembali"', () => {
        renderTable([user()]);

        expect(openMenu('Menu Budi Pasien')).toEqual([
            'Ubah role dan izin',
            'Reset password',
            'Ganti nomor HP',
            'Aktifkan kembali',
        ]);
    });

    it('memilih item memanggil onChangePhone dengan baris itu', () => {
        renderTable([user()]);
        openMenu('Menu Budi Pasien');

        fireEvent.click(
            screen.getByRole('menuitem', { name: 'Ganti nomor HP' }),
        );

        expect(onChangePhone).toHaveBeenCalledWith(
            expect.objectContaining({ id: 7 }),
        );
    });

    it('can_change_phone false (mis. akun aktif): tanpa item "Ganti nomor HP"', () => {
        renderTable([
            user({
                can_change_phone: false,
                account_status: 'active',
                account_status_label: 'Aktif',
            }),
        ]);

        expect(openMenu('Menu Budi Pasien')).not.toContain('Ganti nomor HP');
    });

    it('hanya can_change_phone true: tombol menu tetap dirender dengan satu item', () => {
        renderTable([
            user({
                can_update_access: false,
                can_update_status: false,
                can_reset_password: false,
            }),
        ]);

        expect(openMenu('Menu Budi Pasien')).toEqual(['Ganti nomor HP']);
    });
});
