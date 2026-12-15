import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import Doctors from '@/pages/admin/doctors';

const page = vi.hoisted(() => ({ roles: ['superadmin'] as string[] }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    // D-285/D-289: Data Table membaca `usePage().url` (tanpa ini `parseQuery` gagal pada `url` undefined).
    usePage: () => ({
        url: '/admin/doctors',
        props: { auth: { user: { roles: page.roles } }, errors: {} },
    }),
}));

// MT-T10.5-02 bagian 2 (jalur M11, D-249): item menu "Undangan asisten" hanya terlihat untuk Superadmin/Admin (visibilitas;
// otorisasi di server) dan hanya bila dokter punya cabang di baris.
const DOCTOR = {
    id: 9,
    name: 'Lintas',
    display_name: 'drg. Lintas',
    branches: [{ id: 1, name: 'Cabang Alpha', practice_active: true }],
    late_after_minutes: null,
    assistants_count: 0,
    is_active: true,
};

const INVITE_SETTINGS = {
    valid_days_default: 7,
    valid_days_min: 1,
    valid_days_max: 30,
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
    cleanup();
    vi.unstubAllGlobals();
});

function menuItems(doctor = DOCTOR, canManageAll = true): string[] {
    render(
        <Doctors
            doctors={{
                data: [doctor],
                meta: {
                    current_page: 1,
                    per_page: 10,
                    last_page: 1,
                    from: 1,
                    to: 1,
                    total: 1,
                },
                links: { prev: null, next: null },
            }}
            filters={{ q: null }}
            branches={[]}
            can_manage_all={canManageAll}
            can_create
            can_invite={!canManageAll}
            invite_settings={INVITE_SETTINGS}
        />,
    );
    fireEvent.keyDown(
        screen.getByRole('button', { name: 'Menu drg. Lintas' }),
        { key: 'Enter' },
    );

    return screen
        .getAllByRole('menuitem')
        .map((item) => item.textContent ?? '');
}

describe('admin/doctors — item "Undangan asisten"', () => {
    it('Superadmin: item terakhir setelah aksi yang ada', () => {
        page.roles = ['superadmin'];

        expect(menuItems()).toEqual([
            'Ubah cabang praktik',
            'Nonaktifkan',
            'Undangan asisten',
        ]);
    });

    it('Admin cabang: item terakhir setelah aksi per cabang', () => {
        page.roles = ['admin'];

        // D-628: Admin cabang mengatur hubungan dokter dengan cabangnya lewat "Ubah cabang praktik" (set penuh dalam lingkup).
        expect(menuItems(DOCTOR, false)).toEqual([
            'Ubah cabang praktik',
            'Nonaktifkan di Cabang Alpha',
            'Undangan asisten',
        ]);
    });

    it('pemegang branches.manage non-Admin non-Superadmin: item tidak tampil', () => {
        page.roles = ['patient'];

        expect(menuItems()).not.toContain('Undangan asisten');
    });
});

// Dipindah dari Browser (D-402): D-242 (3b), P6 — tombol utama "Tambah dokter" hanya bagi yang mengelola semua (can_manage_all);
// Admin cabang tidak melihatnya. Isi daftar per cabang dibuktikan Feature `AdminDoctorPracticeTest`.
describe('admin/doctors — tombol "Tambah dokter" mengikuti can_manage_all', () => {
    function renderPage(canManageAll: boolean, canCreate = canManageAll) {
        render(
            <Doctors
                doctors={{
                    data: [DOCTOR],
                    meta: {
                        current_page: 1,
                        per_page: 10,
                        last_page: 1,
                        from: 1,
                        to: 1,
                        total: 1,
                    },
                    links: { prev: null, next: null },
                }}
                filters={{ q: null }}
                branches={[]}
                can_manage_all={canManageAll}
                can_create={canCreate}
                can_invite={false}
                invite_settings={INVITE_SETTINGS}
            />,
        );
    }

    it('can_manage_all true: tombol "Tambah dokter" tampil', () => {
        page.roles = ['superadmin'];
        renderPage(true);

        expect(
            document.querySelector('[data-test="add-doctor-button"]')
                ?.textContent,
        ).toBe('Tambah dokter');
    });

    it('D-628: Admin cabang (can_manage_all false, can_create true): tombol "Tambah dokter" tampil dan dokter tetap tampil', () => {
        page.roles = ['admin'];
        renderPage(false, true);

        expect(
            document.querySelector('[data-test="add-doctor-button"]')
                ?.textContent,
        ).toBe('Tambah dokter');
        expect(screen.getByText('drg. Lintas')).not.toBeNull();
    });

    it('can_create false: tanpa tombol "Tambah dokter"', () => {
        page.roles = ['admin'];
        renderPage(false, false);

        expect(
            document.querySelector('[data-test="add-doctor-button"]'),
        ).toBeNull();
    });
});

// Dipindah dari Browser (D-402): SCHED-02, D-79 — judul halaman "Dokter" dan h1 (h1 halaman hanya ≥1024px, D-46).
describe('admin/doctors — judul dan h1', () => {
    it('SCHED-02, D-79: judul halaman dan h1 "Dokter"', () => {
        page.roles = ['superadmin'];
        render(
            <Doctors
                doctors={{
                    data: [DOCTOR],
                    meta: {
                        current_page: 1,
                        per_page: 10,
                        last_page: 1,
                        from: 1,
                        to: 1,
                        total: 1,
                    },
                    links: { prev: null, next: null },
                }}
                filters={{ q: null }}
                branches={[]}
                can_manage_all
                can_create
                can_invite={false}
                invite_settings={INVITE_SETTINGS}
            />,
        );

        expect(document.querySelector('title')?.textContent).toBe('Dokter');
        expect(document.querySelector('h1')?.textContent).toBe('Dokter');
    });
});

// Dipindah dari Browser (D-402): OPS-07, D-231 a — menu baris Superadmin: "Ubah cabang praktik" lalu "Nonaktifkan"; dokter
// nonaktif menampilkan "Aktifkan kembali". Dokter tanpa cabang tidak punya "Undangan asisten" (D-249).
describe('admin/doctors — menu baris Superadmin menurut status dokter', () => {
    it('OPS-07, D-231 a: dokter aktif tanpa cabang = Ubah cabang praktik lalu Nonaktifkan', () => {
        page.roles = ['superadmin'];

        expect(menuItems({ ...DOCTOR, branches: [] })).toEqual([
            'Ubah cabang praktik',
            'Nonaktifkan',
        ]);
    });

    it('OPS-07, D-231 a: dokter nonaktif tanpa cabang = Ubah cabang praktik lalu Aktifkan kembali', () => {
        page.roles = ['superadmin'];

        expect(
            menuItems({ ...DOCTOR, branches: [], is_active: false }),
        ).toEqual(['Ubah cabang praktik', 'Aktifkan kembali']);
    });

    it('OPS-07, D-231 a, D-249: dokter nonaktif bercabang = Aktifkan kembali lalu Undangan asisten', () => {
        page.roles = ['superadmin'];

        expect(menuItems({ ...DOCTOR, is_active: false })).toEqual([
            'Ubah cabang praktik',
            'Aktifkan kembali',
            'Undangan asisten',
        ]);
    });
});
