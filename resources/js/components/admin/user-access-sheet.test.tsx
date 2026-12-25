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
    AdminBranch,
    AdminUser,
    RoleOption,
} from '@/components/admin/user-options';

const put = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { put } }));

// Harapan: kontrak D-213 dan D-439 ("Kontrak kelola role dan status akun", domains/02-access-organization/backend.md §1.1): `PUT
// /admin/users/{user}/access` body {roles, branch_ids} — key roles WAJIB hadir (boleh []), roles hanya role assignable, tanpa
// key permissions (izin langsung per akun tidak ada), 422 key roles(.N) dengan pesan server;
// design/04-components/01-buttons-forms.md §5 (galat di bawah field + fokus ke galat pertama), design/04-components/05-overlays-feedback.md §2 (sheet); keputusan D-214 (c) dan D-580: judul "Ubah role dan
// izin {nama}" tetap, satu legend "Role" tanpa "Izin tambahan", role dokter/pasien tercentang + disabled bila dimiliki dan disembunyikan
// bila tidak, kalimat server "Role Dokter dan Pasien tidak dapat diubah dari halaman ini.", "Simpan" + "Kembali".
const ROLE_OPTIONS: RoleOption[] = [
    { name: 'patient', label: 'Pasien', assignable: false },
    { name: 'assistant', label: 'Asisten', assignable: true },
    { name: 'doctor', label: 'Dokter', assignable: false },
    { name: 'admin', label: 'Admin', assignable: true },
    { name: 'superadmin', label: 'Superadmin', assignable: true },
];

function user(overrides: Partial<AdminUser> = {}): AdminUser {
    return {
        id: 7,
        name: 'Citra Petugas',
        phone: '6281234567890',
        roles: [{ name: 'assistant', label: 'Asisten' }],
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

function renderSheet(
    target: AdminUser = user(),
    branchOptions: AdminBranch[] = [],
) {
    return render(
        <UserAccessSheet
            user={target}
            roleOptions={ROLE_OPTIONS}
            branchOptions={branchOptions}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function describedBy(label: string): string | null {
    return screen.getByLabelText(label).getAttribute('aria-describedby');
}

/** Id yang menunjuk elemen yang tidak ada membuat keterangan hilang tanpa terlihat. */
function expectDescriptionsExist() {
    const ids = [...document.querySelectorAll('[aria-describedby]')].flatMap(
        (element) => element.getAttribute('aria-describedby')!.split(' '),
    );

    for (const id of ids) {
        expect(document.getElementById(id), id).not.toBeNull();
    }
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
    it('judul memuat nama, satu fieldset berlegend Role tanpa Izin tambahan, "Simpan" + "Kembali"', () => {
        renderSheet();

        expect(
            screen.getByRole('dialog', {
                name: 'Ubah role dan izin Citra Petugas',
            }),
        ).not.toBeNull();
        expect(screen.getByRole('group', { name: 'Role' })).not.toBeNull();
        expect(
            screen.queryByRole('group', { name: 'Izin tambahan' }),
        ).toBeNull();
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

    it('tanpa izin tambahan: tidak ada grup, kotak, maupun bantuan izin, hanya satu grup Role', () => {
        renderSheet();

        expect(
            screen.queryByText(
                'Izin di luar izin bawaan role. Izin klinis tidak dapat diberikan dari halaman ini.',
            ),
        ).toBeNull();
        expect(
            screen.queryByRole('group', { name: 'Izin tambahan' }),
        ).toBeNull();
        expect(screen.getAllByRole('group')).toHaveLength(1);
        expect(screen.queryByLabelText('Lihat laporan')).toBeNull();
    });

    it('kirim PUT access dengan roles hanya yang assignable dan tanpa key permissions', () => {
        renderSheet(
            user({
                roles: [
                    { name: 'doctor', label: 'Dokter' },
                    { name: 'assistant', label: 'Asisten' },
                ],
            }),
        );

        fireEvent.click(screen.getByLabelText('Superadmin'));
        submit();

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/admin/users/7/access');
        expect(put.mock.calls[0][1]).toEqual({
            roles: ['assistant', 'superadmin'],
            branch_ids: [],
        });
        expect(lastOptions()).toMatchObject({ preserveScroll: true });
    });

    it('mencabut semua tetap mengirim roles dan branch_ids sebagai array kosong', () => {
        renderSheet();

        fireEvent.click(screen.getByLabelText('Asisten'));
        submit();

        expect(put.mock.calls[0][1]).toEqual({
            roles: [],
            branch_ids: [],
        });
    });

    it('422: galat roles di bawah fieldset Role; tanpa fieldset Izin tambahan, aria + fokus ke kotak pertama yang bergalat', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                roles: 'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.',
            });
            lastOptions().onFinish();
        });

        expect(document.getElementById('roles-error')?.textContent).toBe(
            'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.',
        );
        expect(document.getElementById('permissions-error')).toBeNull();
        const firstRole = screen.getByLabelText('Asisten');
        expect(firstRole.getAttribute('id')).toBe('roles');
        expect(firstRole.getAttribute('aria-invalid')).toBe('true');
        expect(firstRole.getAttribute('aria-describedby')).toContain(
            'roles-error',
        );
        expect(document.activeElement).toBe(firstRole);
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan kotak terkunci tidak hilang saat galat.
    it('kotak terkunci karena konflik: aria-describedby galat lalu bantuan, dan bantuan tetap ada', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Superadmin'));
        const admin = screen.getByLabelText('Admin');

        expect(admin.getAttribute('aria-describedby')).toBe(
            'roles-conflict-help',
        );

        submit();
        act(() => {
            lastOptions().onStart();
            lastOptions().onError({ roles: 'Peran tidak valid.' });
            lastOptions().onFinish();
        });

        expect(admin.getAttribute('aria-describedby')).toBe(
            'roles-error roles-conflict-help',
        );
        expect(document.getElementById('roles-conflict-help')).not.toBeNull();
    });

    it('galat permissions dari server tidak punya field: tidak ada pesan izin dan kotak role tidak ditandai', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                permissions: 'Izin yang dipilih tidak valid.',
            });
            lastOptions().onFinish();
        });

        expect(document.getElementById('permissions-error')).toBeNull();
        expect(
            screen.getByLabelText('Asisten').getAttribute('aria-invalid'),
        ).not.toBe('true');
    });

    it('sukses menutup sheet; toast dari flash server (tanpa toast klien)', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    // Harapan: design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis (alasan terkunci dan bantuan
    // cabang dibacakan lewat `aria-describedby`; galat lalu bantuan).
    const DOCTOR = user({
        roles: [
            { name: 'doctor', label: 'Dokter' },
            { name: 'assistant', label: 'Asisten' },
        ],
    });
    const ACTIVE_BRANCHES: AdminBranch[] = [
        { id: 1, name: 'Cabang Utara' },
        { id: 2, name: 'Cabang Selatan' },
    ];
    const INACTIVE_BRANCH: AdminBranch = { id: 3, name: 'Cabang Lama' };

    function admin(branches: AdminBranch[]): AdminUser {
        return user({
            roles: [{ name: 'admin', label: 'Admin' }],
            branches,
        });
    }

    it('PK-63: kotak role terkunci membacakan alasannya, kotak lain tidak menunjuk apa pun', () => {
        renderSheet(DOCTOR);

        expect(describedBy('Dokter')).toBe('roles-help');
        expect(describedBy('Asisten')).toBeNull();
        expectDescriptionsExist();
    });

    it('PK-63: galat roles pada kotak terkunci dibacakan sebelum alasannya', () => {
        renderSheet(DOCTOR);
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({ roles: 'Peran tidak valid.' });
            lastOptions().onFinish();
        });

        expect(describedBy('Dokter')).toBe('roles-error roles-help');
        expectDescriptionsExist();
    });

    it('PK-63: tiap cabang aktif membacakan bantuan cabang, cabang nonaktif membacakan alasan terkunci', () => {
        renderSheet(
            admin([ACTIVE_BRANCHES[0], INACTIVE_BRANCH]),
            ACTIVE_BRANCHES,
        );

        expect(describedBy('Cabang Utara')).toBe('branch_ids-help');
        expect(describedBy('Cabang Selatan')).toBe('branch_ids-help');
        expect(describedBy('Cabang Lama (nonaktif)')).toBe(
            'branch_ids-locked-help',
        );
        expectDescriptionsExist();
    });

    it('PK-63: simpan Admin tanpa cabang aktif: galat lalu bantuan di tiap cabang', () => {
        renderSheet(admin([INACTIVE_BRANCH]), ACTIVE_BRANCHES);
        submit();

        expect(put).not.toHaveBeenCalled();
        for (const branch of ['Cabang Utara', 'Cabang Selatan']) {
            expect(describedBy(branch)).toBe(
                'branch_ids-error branch_ids-help',
            );
        }
        expect(describedBy('Cabang Lama (nonaktif)')).toBe(
            'branch_ids-error branch_ids-locked-help',
        );
        expectDescriptionsExist();
    });
});
