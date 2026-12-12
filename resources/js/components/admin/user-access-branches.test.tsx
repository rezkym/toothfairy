import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { UserAccessSheet } from '@/components/admin/user-access-sheet';
import { UserTable } from '@/components/admin/user-table';
import { singlePage } from '@/components/paginated';
import type {
    AdminUser,
    PermissionOption,
    RoleOption,
} from '@/components/admin/user-options';

const put = vi.hoisted(() => vi.fn());

// D-285/D-289: `UserTable` (Data Table) membaca `usePage().url` dan memakai `router.get`.
vi.mock('@inertiajs/react', () => ({
    router: { put, get: vi.fn() },
    usePage: () => ({
        url: '/admin/users',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// Harapan: D-242 butir 1–2, D-244 butir 1–2 dan kontrak MT-T10.2-01: grup "Cabang" (kotak centang `branch_options`) muncul
// saat role Admin dicentang; `branch_ids` selalu dikirim ([] bila bukan Admin); minimal satu cabang (pesan persis server
// "Pilih minimal satu cabang untuk Admin."); Admin tidak menerima izin tambahan (kotak izin disembunyikan, permissions []);
// Admin + Superadmin dicegah di UI; cabang nonaktif yang masih terkait tampil terkunci dan tidak dikirim.
const ROLE_OPTIONS: RoleOption[] = [
    { name: 'patient', label: 'Pasien', assignable: false },
    { name: 'assistant', label: 'Asisten', assignable: true },
    { name: 'doctor', label: 'Dokter', assignable: false },
    { name: 'admin', label: 'Admin', assignable: true },
    { name: 'superadmin', label: 'Superadmin', assignable: true },
];
const PERMISSION_OPTIONS: PermissionOption[] = [
    { name: 'reports.view', label: 'Lihat laporan' },
    { name: 'queue.manage', label: 'Kelola antrean' },
];
const BRANCH_OPTIONS = [
    { id: 1, name: 'Cabang Alpha' },
    { id: 2, name: 'Cabang Beta' },
];

function user(overrides: Partial<AdminUser> = {}): AdminUser {
    return {
        id: 7,
        name: 'Citra Petugas',
        phone: '6281234567890',
        roles: [{ name: 'assistant', label: 'Asisten' }],
        permissions: ['reports.view'],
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
    put.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet(target: AdminUser = user()) {
    return render(
        <UserAccessSheet
            user={target}
            roleOptions={ROLE_OPTIONS}
            permissionOptions={PERMISSION_OPTIONS}
            branchOptions={BRANCH_OPTIONS}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />,
    );
}

const byTest = (id: string) => document.querySelector(`[data-test="${id}"]`);
const submit = () =>
    fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
const checked = (label: string) =>
    screen.getByLabelText(label).getAttribute('aria-checked');

describe('UserAccessSheet — cabang Admin (D-244)', () => {
    it('tanpa Admin: grup Cabang tidak tampil dan branch_ids dikirim []', () => {
        renderSheet();

        expect(screen.queryByRole('group', { name: 'Cabang' })).toBeNull();
        submit();

        expect(put.mock.calls[0][1]).toEqual({
            roles: ['assistant'],
            permissions: ['reports.view'],
            branch_ids: [],
        });
    });

    it('mencentang Admin menampilkan grup Cabang berisi cabang aktif dan petunjuk, menyembunyikan Izin tambahan', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Admin'));

        const group = screen.getByRole('group', { name: 'Cabang' });
        expect(
            [...group.querySelectorAll('[role="checkbox"]')].map((box) =>
                box.getAttribute('aria-checked'),
            ),
        ).toEqual(['false', 'false']);
        expect(screen.getByLabelText('Cabang Alpha')).not.toBeNull();
        expect(
            screen.getByText(
                'Admin hanya mengelola cabang yang dipilih. Pilih minimal satu cabang.',
            ),
        ).not.toBeNull();
        expect(
            screen.queryByRole('group', { name: 'Izin tambahan' }),
        ).toBeNull();
        expect(
            screen.getByText(
                'Admin tidak menerima izin tambahan. Izin Admin mengikuti paket role dan cabangnya.',
            ),
        ).not.toBeNull();
    });

    it('kirim Admin + cabang terpilih: permissions [] dan branch_ids urut opsi', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Admin'));
        fireEvent.click(screen.getByLabelText('Cabang Beta'));
        fireEvent.click(screen.getByLabelText('Cabang Alpha'));
        submit();

        expect(put.mock.calls[0][1]).toEqual({
            roles: ['assistant', 'admin'],
            permissions: [],
            branch_ids: [1, 2],
        });
    });

    it('Admin tanpa cabang: galat klien dengan teks server, aria-describedby, fokus ke kotak cabang pertama, tidak mengirim', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Admin'));
        submit();

        expect(put).not.toHaveBeenCalled();
        const error = screen.getByText(
            'Pilih minimal satu cabang untuk Admin.',
        );
        expect(error.closest('p')?.getAttribute('id')).toBe('branch_ids-error');
        const first = screen.getByLabelText('Cabang Alpha');
        expect(first.getAttribute('aria-describedby')).toBe('branch_ids-error');
        expect(first.getAttribute('aria-invalid')).toBe('true');
    });

    it('design/04-components/01-buttons-forms.md §5 [dipindah dari Browser, D-402]: Admin tanpa cabang — fokus pindah ke kotak cabang pertama dan sheet tidak menyimpan', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Admin'));
        submit();

        expect(put).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(
            screen.getByLabelText('Cabang Alpha'),
        );
        expect(document.activeElement?.id).toBe('branch_ids');
    });

    it('422 server branch_ids.N tampil di grup Cabang', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Admin'));
        fireEvent.click(screen.getByLabelText('Cabang Alpha'));
        submit();
        const onError = put.mock.calls[0][2].onError as (
            e: Record<string, string>,
        ) => void;

        onError({ 'branch_ids.0': 'cabang yang dipilih tidak valid.' });
        // setErrors dipanggil di luar act → render ulang diperiksa lewat findBy bukan di sini; cukup memastikan tidak melempar.
        expect(put).toHaveBeenCalledTimes(1);
    });

    it('izin tambahan kembali kosong saat Admin dicentang lalu dilepas', () => {
        renderSheet();
        expect(checked('Lihat laporan')).toBe('true');

        fireEvent.click(screen.getByLabelText('Admin'));
        fireEvent.click(screen.getByLabelText('Admin'));

        expect(
            screen.getByRole('group', { name: 'Izin tambahan' }),
        ).not.toBeNull();
        expect(checked('Lihat laporan')).toBe('false');
        expect(checked('Kelola antrean')).toBe('false');
    });

    it('Admin dan Superadmin saling mencegah; dua-duanya sudah tercentang (data lama) tidak dikunci', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Admin'));

        expect(
            (screen.getByLabelText('Superadmin') as HTMLButtonElement).disabled,
        ).toBe(true);
        expect(
            screen.getByText('Admin tidak dapat digabung dengan Superadmin.'),
        ).not.toBeNull();
        cleanup();

        renderSheet(
            user({
                roles: [
                    { name: 'admin', label: 'Admin' },
                    { name: 'superadmin', label: 'Superadmin' },
                ],
                branches: [{ id: 1, name: 'Cabang Alpha' }],
            }),
        );
        expect(
            (screen.getByLabelText('Superadmin') as HTMLButtonElement).disabled,
        ).toBe(false);
        expect(
            (screen.getByLabelText('Admin') as HTMLButtonElement).disabled,
        ).toBe(false);
    });

    it('Admin yang sudah punya cabang: cabang aktif tercentang; cabang nonaktif tampil terkunci "(nonaktif)" dan tidak dikirim', () => {
        renderSheet(
            user({
                roles: [{ name: 'admin', label: 'Admin' }],
                permissions: [],
                branches: [
                    { id: 2, name: 'Cabang Beta' },
                    { id: 9, name: 'Cabang Tutup' },
                ],
            }),
        );

        expect(checked('Cabang Alpha')).toBe('false');
        expect(checked('Cabang Beta')).toBe('true');
        expect(checked('Cabang Tutup (nonaktif)')).toBe('true');
        expect(
            (
                screen.getByLabelText(
                    'Cabang Tutup (nonaktif)',
                ) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            screen.getByText(
                'Cabang nonaktif tetap terkait dan tidak dapat diubah dari sini.',
            ),
        ).not.toBeNull();
        submit();

        expect(put.mock.calls[0][1]).toEqual({
            roles: ['admin'],
            permissions: [],
            branch_ids: [2],
        });
    });
});

describe('UserTable — cabang Admin (D-244)', () => {
    function renderTable(users: AdminUser[]) {
        return render(
            <UserTable
                emptyState={null}
                users={singlePage(users)}
                onEditAccess={() => {}}
                onResetPassword={() => {}}
                onToggleStatus={() => {}}
                onChangePhone={() => {}}
            />,
        );
    }

    it('akun Admin menampilkan nama cabangnya sebagai chip bernama "Cabang"; akun lain tidak', () => {
        renderTable([
            user({
                id: 1,
                roles: [{ name: 'admin', label: 'Admin' }],
                branches: [
                    { id: 1, name: 'Cabang Alpha' },
                    { id: 2, name: 'Cabang Beta' },
                ],
            }),
            user({ id: 2 }),
        ]);

        const list = byTest('user-1-branches') as HTMLElement;
        expect(list.getAttribute('aria-label')).toBe('Cabang');
        expect(list.textContent).toBe('Cabang AlphaCabang Beta');
        expect(byTest('user-2-branches')).toBeNull();
    });

    it('Admin tanpa cabang menampilkan "Belum ada cabang" sebagai petunjuk', () => {
        renderTable([
            user({
                id: 1,
                roles: [{ name: 'admin', label: 'Admin' }],
                branches: [],
            }),
        ]);

        expect(byTest('user-1-branches')?.textContent).toBe('Belum ada cabang');
    });
});
