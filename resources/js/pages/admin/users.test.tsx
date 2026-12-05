import { cleanup, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { AdminUser } from '@/components/admin/user-options';
import { stubMatchMedia } from '@/hooks/stub-match-media';
import Users from '@/pages/admin/users';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({
        url: '/admin/users',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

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

function user(id: number, name: string): AdminUser {
    return {
        id,
        name,
        phone: '6281234567890',
        roles: [{ name: 'assistant', label: 'Asisten' }],
        permissions: [],
        branches: [],
        account_status: 'active',
        account_status_label: 'Aktif',
        last_login_at: null,
        can_update_access: false,
        can_update_status: true,
        can_reset_password: true,
        can_change_phone: false,
    };
}

function renderPage(
    canManageAll: boolean,
    rows: AdminUser[],
    filters: { q: string | null; role: string | null } = {
        q: null,
        role: null,
    },
) {
    return render(
        <Users
            users={{
                data: rows,
                meta: {
                    current_page: 1,
                    per_page: 10,
                    last_page: 1,
                    from: rows.length === 0 ? null : 1,
                    to: rows.length === 0 ? null : rows.length,
                    total: rows.length,
                },
                links: { prev: null, next: null },
            }}
            filters={filters}
            role_options={[
                { name: 'assistant', label: 'Asisten', assignable: true },
            ]}
            permission_options={[]}
            branch_options={[]}
            can_manage_all={canManageAll}
        />,
    );
}

// Harapan dipindah dari Browser (D-402): design/06 §5 baris admin/users, D-81 (judul, tombol utama "Tambah pengguna"), D-214 (a),
// D-242 (3c) dan D-244 (2) (Admin cabang: tanpa tombol, kalimat lingkup), D-273 (kosong tetap berbentuk tabel), D-291.
describe('admin/users (ACCESS-08, D-81)', () => {
    it('ACCESS-08, D-81: judul halaman, h1, dan tombol utama "Tambah pengguna"', () => {
        renderPage(true, [user(1, 'Rina Superadmin')]);

        expect(document.querySelector('title')?.textContent).toBe('Pengguna');
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('Pengguna');
        expect(
            document.querySelector('[data-test="add-user-button"]')
                ?.textContent,
        ).toBe('Tambah pengguna');
    });

    it('ACCESS-08, D-214 (a), D-291: satu tombol utama di halaman — "Tambah pengguna" — dan rentang baris di bawah tabel', () => {
        renderPage(true, [user(1, 'Rina Superadmin'), user(2, 'Budi Pasien')]);

        // Asersi kelas (`bg-primary-gradient` = tombol utama, design/06 §5): kelas itu satu-satunya penanda tombol utama (Button tanpa atribut varian), jadi diusulkan sebagai pengecualian 06 §E di luar D-385 (2), menunggu keputusan orchestrator (OQ-110).
        const primary = Array.from(
            document.querySelectorAll('button[data-slot="button"]'),
        ).filter((button) => button.className.includes('bg-primary-gradient'));

        expect(primary.map((button) => button.textContent)).toEqual([
            'Tambah pengguna',
        ]);
        expect(
            document.querySelector(
                '[data-test="user-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–2 dari 2');
    });

    it('D-242 (3c), D-244 (2): Superadmin tidak melihat kalimat lingkup', () => {
        renderPage(true, [user(1, 'Rina Superadmin')]);

        expect(
            screen.queryByText(
                'Menampilkan akun dokter dan asisten di cabang Anda.',
            ),
        ).toBeNull();
    });

    it('D-242 (3c), D-244 (2): Admin cabang (can_manage_all false) melihat kalimat lingkup dan tanpa "Tambah pengguna"', () => {
        renderPage(false, [user(2, 'Rina Dokter')]);

        expect(
            screen.getByText(
                'Menampilkan akun dokter dan asisten di cabang Anda.',
            ),
        ).not.toBeNull();
        expect(screen.getByText('Rina Dokter')).not.toBeNull();
        expect(
            document.querySelector('[data-test="add-user-button"]'),
        ).toBeNull();
    });

    it('D-273: Admin cabang tanpa filter dan tanpa akun melihat "Belum ada dokter atau asisten di cabang Anda."', () => {
        renderPage(false, []);

        expect(
            document.querySelector('[data-test="user-empty"]')?.textContent,
        ).toBe('Belum ada dokter atau asisten di cabang Anda.');
    });

    it('D-273: hasil cari kosong menampilkan "Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role."', () => {
        renderPage(true, [], { q: 'zzz', role: null });

        expect(
            document.querySelector('[data-test="user-empty"]')?.textContent,
        ).toBe(
            'Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role.',
        );
    });
});
