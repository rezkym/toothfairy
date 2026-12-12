import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { UserAccessSheet } from '@/components/admin/user-access-sheet';
import type {
    AdminUser,
    PermissionOption,
    RoleOption,
} from '@/components/admin/user-options';

const put = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { put } }));

// Harapan: kontrak D-213 ("Kontrak kelola role, izin langsung, dan status akun", domains/02-access-organization/backend.md §1.1): `PUT
// /admin/users/{user}/access` body {roles, permissions} — kedua key WAJIB hadir (boleh []), roles hanya role assignable,
// permissions ⊂ 13 izin non-klinis dari `permission_options`, 422 key roles/permissions(.N) dengan pesan server;
// design/04-components/01-buttons-forms.md §5 (galat di bawah field + fokus ke galat pertama), design/04-components/05-overlays-feedback.md §2 (sheet); keputusan D-214 (c): judul "Ubah role dan
// izin {nama}", legend "Role" dan "Izin tambahan", role dokter/pasien tercentang + disabled bila dimiliki dan disembunyikan
// bila tidak, kalimat server "Role Dokter dan Pasien tidak dapat diubah dari halaman ini.", "Simpan" + "Kembali".
const ROLE_OPTIONS: RoleOption[] = [
    { name: 'patient', label: 'Pasien', assignable: false },
    { name: 'assistant', label: 'Asisten', assignable: true },
    { name: 'doctor', label: 'Dokter', assignable: false },
    { name: 'admin', label: 'Admin', assignable: true },
    { name: 'superadmin', label: 'Superadmin', assignable: true },
];

const PERMISSION_OPTIONS: PermissionOption[] = [
    { name: 'appointments.manage', label: 'Kelola pendaftaran' },
    { name: 'reports.view', label: 'Lihat laporan' },
    { name: 'reports.export', label: 'Ekspor laporan' },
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

const onOpenChange = vi.fn();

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
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet(target: AdminUser = user()) {
    return render(
        <UserAccessSheet
            user={target}
            roleOptions={ROLE_OPTIONS}
            permissionOptions={PERMISSION_OPTIONS}
            branchOptions={[]}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function submit() {
    fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
}

function lastOptions() {
    return put.mock.calls[0][2];
}

function checked(label: string): string | null {
    return screen.getByLabelText(label).getAttribute('aria-checked');
}

describe('UserAccessSheet (D-213, D-214 c)', () => {
    it('judul memuat nama, dua fieldset berlegend, "Simpan" + "Kembali"', () => {
        renderSheet();

        expect(
            screen.getByRole('dialog', {
                name: 'Ubah role dan izin Citra Petugas',
            }),
        ).not.toBeNull();
        expect(screen.getByRole('group', { name: 'Role' })).not.toBeNull();
        expect(
            screen.getByRole('group', { name: 'Izin tambahan' }),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Simpan' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
    });

    it('role assignable bisa dicentang sesuai kepemilikan; dokter/pasien yang tidak dimiliki disembunyikan, tanpa kalimat penjelas', () => {
        renderSheet();

        expect(checked('Asisten')).toBe('true');
        expect(checked('Admin')).toBe('false');
        expect(checked('Superadmin')).toBe('false');
        expect(screen.queryByLabelText('Dokter')).toBeNull();
        expect(screen.queryByLabelText('Pasien')).toBeNull();
        expect(
            screen.queryByText(
                'Role Dokter dan Pasien tidak dapat diubah dari halaman ini.',
            ),
        ).toBeNull();
        expect(
            (screen.getByLabelText('Asisten') as HTMLButtonElement).disabled,
        ).toBe(false);
    });

    it('role dokter dan pasien yang dimiliki tampil tercentang + disabled dengan kalimat server', () => {
        renderSheet(
            user({
                roles: [
                    { name: 'patient', label: 'Pasien' },
                    { name: 'doctor', label: 'Dokter' },
                    { name: 'assistant', label: 'Asisten' },
                ],
            }),
        );

        for (const label of ['Pasien', 'Dokter']) {
            expect(checked(label)).toBe('true');
            expect(
                (screen.getByLabelText(label) as HTMLButtonElement).disabled,
            ).toBe(true);
        }
        expect(
            screen.getByText(
                'Role Dokter dan Pasien tidak dapat diubah dari halaman ini.',
            ),
        ).not.toBeNull();
    });

    it('13 izin tambahan: label dari server, urut server, tercentang sesuai izin langsung, dengan bantuan', () => {
        renderSheet();

        expect(
            screen.getByText(
                'Izin di luar izin bawaan role. Izin klinis tidak dapat diberikan dari halaman ini.',
            ),
        ).not.toBeNull();
        const group = screen.getByRole('group', { name: 'Izin tambahan' });
        const boxes = group.querySelectorAll('[role="checkbox"]');

        expect(
            [...boxes].map((box) => box.getAttribute('aria-checked')),
        ).toEqual(['false', 'true', 'false']);
        expect(checked('Kelola pendaftaran')).toBe('false');
        expect(checked('Lihat laporan')).toBe('true');
        expect(checked('Ekspor laporan')).toBe('false');
    });

    it('kirim PUT access dengan roles hanya yang assignable dan permissions urut opsi, bukan izin di luar opsi', () => {
        renderSheet(
            user({
                roles: [
                    { name: 'doctor', label: 'Dokter' },
                    { name: 'assistant', label: 'Asisten' },
                ],
                // `medical-records.view` izin langsung di luar 13 opsi: tidak dikirim (server tidak menyentuhnya).
                permissions: ['medical-records.view', 'reports.view'],
            }),
        );

        fireEvent.click(screen.getByLabelText('Superadmin'));
        fireEvent.click(screen.getByLabelText('Ekspor laporan'));
        fireEvent.click(screen.getByLabelText('Kelola pendaftaran'));
        submit();

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/admin/users/7/access');
        expect(put.mock.calls[0][1]).toEqual({
            roles: ['assistant', 'superadmin'],
            permissions: [
                'appointments.manage',
                'reports.view',
                'reports.export',
            ],
            branch_ids: [],
        });
        expect(lastOptions()).toMatchObject({ preserveScroll: true });
    });

    it('mencabut semua tetap mengirim kedua key sebagai array kosong', () => {
        renderSheet();

        fireEvent.click(screen.getByLabelText('Asisten'));
        fireEvent.click(screen.getByLabelText('Lihat laporan'));
        submit();

        expect(put.mock.calls[0][1]).toEqual({
            roles: [],
            permissions: [],
            branch_ids: [],
        });
    });

    it('422: galat roles di bawah fieldset Role dan permissions.N di fieldset Izin tambahan, aria + fokus ke kotak pertama yang bergalat', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                roles: 'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.',
                'permissions.0': 'Izin yang dipilih tidak valid.',
            });
            lastOptions().onFinish();
        });

        expect(document.getElementById('roles-error')?.textContent).toBe(
            'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.',
        );
        expect(document.getElementById('permissions-error')?.textContent).toBe(
            'Izin yang dipilih tidak valid.',
        );
        const firstRole = screen.getByLabelText('Asisten');
        expect(firstRole.getAttribute('id')).toBe('roles');
        expect(firstRole.getAttribute('aria-invalid')).toBe('true');
        expect(firstRole.getAttribute('aria-describedby')).toContain(
            'roles-error',
        );
        expect(document.activeElement).toBe(firstRole);
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('galat hanya permissions memindahkan fokus ke izin pertama', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                permissions: 'Izin yang dipilih tidak valid.',
            });
            lastOptions().onFinish();
        });

        expect(document.activeElement).toBe(
            screen.getByLabelText('Kelola pendaftaran'),
        );
    });

    it('sukses menutup sheet; toast dari flash server (tanpa toast klien)', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
