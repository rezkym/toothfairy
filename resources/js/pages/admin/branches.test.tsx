import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import Branches from '@/pages/admin/branches';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({
        url: '/admin/branches',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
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

const META = {
    current_page: 1,
    per_page: 10,
    last_page: 1,
    from: 1,
    to: 1,
    total: 1,
};
const LINKS = { prev: null, next: null };
const BRANCH = {
    id: 4,
    name: 'Cabang Cempaka',
    address: 'Jl. Cempaka 12',
    contact_phone: null,
    timezone: 'Asia/Makassar',
    is_active: true,
    can_manage_opening_hours: false,
};

function renderPage(canManageAll: boolean, rows = [BRANCH]) {
    return render(
        <Branches
            branches={{
                data: rows,
                meta: { ...META, total: rows.length, to: rows.length },
                links: LINKS,
            }}
            filters={{ q: null }}
            can_manage_all={canManageAll}
        />,
    );
}

// Harapan dipindah dari Browser (D-402): domains/02-access-organization/ui.md §2.1 (baris admin/branches), D-77, D-242 (3a), D-244 (2).
describe('admin/branches (SCHED-01, D-77)', () => {
    it('SCHED-01, D-77: judul halaman, h1, dan tombol utama "Tambah cabang"', () => {
        renderPage(true);

        expect(document.querySelector('title')?.textContent).toBe('Cabang');
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('Cabang');
        expect(
            document.querySelector('[data-test="add-branch-button"]')
                ?.textContent,
        ).toBe('Tambah cabang');
    });

    it('SCHED-01, D-77: daftar kosong menampilkan kalimat state kosong dan tombol utama tetap ada', () => {
        renderPage(true, []);

        expect(
            screen.getByText(
                'Belum ada cabang. Tambah cabang untuk mulai mengatur dokter dan jadwal.',
            ),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="add-branch-button"]')
                ?.textContent,
        ).toBe('Tambah cabang');
    });

    it('D-242 (3a), D-244 (2), D-628: Admin cabang (can_manage_all false) hanya melihat cabangnya, tanpa "Tambah cabang"; sheet ubah memuat zona waktu dan status', () => {
        renderPage(false);

        expect(screen.getByText('Cabang Cempaka')).not.toBeNull();
        expect(
            document.querySelector('[data-test="add-branch-button"]'),
        ).toBeNull();

        fireEvent.keyDown(
            document.querySelector(
                '[data-test="branch-4-menu"]',
            ) as HTMLElement,
            { key: 'Enter' },
        );
        fireEvent.click(
            document.querySelector(
                '[data-test="edit-branch-4"]',
            ) as HTMLElement,
        );

        expect(document.querySelector('[name="timezone"]')).not.toBeNull();
        expect(document.querySelector('[name="is_active"]')).not.toBeNull();
        expect(screen.queryByText(/hanya dapat diubah Superadmin/)).toBeNull();
    });
});
