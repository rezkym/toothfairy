import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';

import type { Treatment } from '@/components/admin/treatment-sheet';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import Treatments from '@/pages/admin/treatments';

const { pageState } = vi.hoisted(() => ({
    pageState: { roles: ['superadmin'] },
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/treatments',
        props: {
            errors: {},
            clinicTimezone: 'Asia/Jakarta',
            auth: { user: { roles: pageState.roles } },
        },
    }),
}));

beforeAll(() => {
    stubMatchMedia();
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
    pageState.roles = ['superadmin'];
});

// Harapan: domains/06-clinical-records/ui.md §7.1, §7.4, dan §7.5.
const SUPERADMIN_TEXT =
    'Tindakan yang bisa dipilih dokter. Tindakan yang Anda tambahkan berlaku di semua cabang.';
const ADMIN_TEXT =
    'Tindakan yang bisa dipilih dokter. Tindakan yang Anda tambahkan hanya berlaku di cabang Anda.';
const TIMUR = { id: 1, name: 'Cabang Timur' };
const CLOSED_BRANCH_ROW: Treatment = {
    id: 7,
    name: 'Paket lama',
    origin: 'branch',
    branch: { id: 9, name: 'Cabang Tutup' },
    is_active: true,
    can_rename: true,
    can_update: true,
};

function renderPage(
    props: Partial<Parameters<typeof Treatments>[0]> = {},
): void {
    render(
        <Treatments
            treatments={[]}
            filters={{ branch_id: null }}
            filter_branches={[]}
            create_branches={[]}
            can_create
            {...props}
        />,
    );
}

function addButton(): HTMLElement | null {
    return document.querySelector('[data-test="add-treatment-button"]');
}

describe('admin/treatments', () => {
    it('judul tab, h1, tombol utama, dan kalimat daftar kosong', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Bank tindakan',
        );
        expect(document.querySelector('h1')?.textContent).toBe('Bank tindakan');
        expect(addButton()?.textContent).toBe('Tambah tindakan');
        expect(
            screen.getByText(
                'Belum ada tindakan. Tambah tindakan agar dokter bisa memilihnya.',
            ),
        ).not.toBeNull();
    });

    it.each([
        [['superadmin'], SUPERADMIN_TEXT, ADMIN_TEXT],
        [['admin'], ADMIN_TEXT, SUPERADMIN_TEXT],
        [['admin', 'superadmin'], SUPERADMIN_TEXT, ADMIN_TEXT],
    ])('penjelas menurut role %s', (roles, shown, hidden) => {
        pageState.roles = roles;
        renderPage();

        expect(screen.getByText(shown)).not.toBeNull();
        expect(screen.queryByText(hidden)).toBeNull();
    });

    it('Superadmin mendapat saringan cabang, juga saat klinik belum punya cabang', () => {
        renderPage();

        expect(screen.getByRole('combobox', { name: 'Cabang' })).not.toBeNull();
    });

    it('Admin cabang tidak mendapat saringan', () => {
        pageState.roles = ['admin'];
        renderPage({ create_branches: [TIMUR] });

        expect(screen.queryByRole('combobox', { name: 'Cabang' })).toBeNull();
    });

    it('tombol tambah hanya bila can_create', () => {
        pageState.roles = ['admin'];
        renderPage({ can_create: false });

        expect(addButton()).toBeNull();
    });

    it('satu cabang aktif dan satu nonaktif: baris cabang nonaktif tetap terlihat dan panel tambah tanpa isian Cabang', () => {
        pageState.roles = ['admin'];
        renderPage({
            treatments: [CLOSED_BRANCH_ROW],
            create_branches: [TIMUR],
        });

        expect(screen.getByText('Paket lama')).not.toBeNull();
        expect(screen.getByText('Cabang Tutup')).not.toBeNull();
        fireEvent.click(addButton()!);
        expect(document.getElementById('name')).not.toBeNull();
        expect(document.getElementById('branch_id')).toBeNull();
    });

    it('"Ubah" membuka panel tindakan itu', () => {
        renderPage({ treatments: [CLOSED_BRANCH_ROW] });

        fireEvent.click(
            screen.getByRole('button', { name: 'Ubah Paket lama' }),
        );

        expect(
            document.querySelector('[data-slot="sheet-title"]')?.textContent,
        ).toBe('Ubah tindakan Paket lama');
    });

    it('tidak ada teks "Hapus" di halaman maupun panel', () => {
        renderPage({ treatments: [CLOSED_BRANCH_ROW] });
        fireEvent.click(
            screen.getByRole('button', { name: 'Ubah Paket lama' }),
        );

        expect(document.body.textContent).not.toContain('Hapus');
    });
});
