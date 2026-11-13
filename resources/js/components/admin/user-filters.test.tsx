import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { UserFilters } from '@/components/admin/user-filters';
import { usersUrl } from '@/components/admin/user-options';
import type { RoleOption } from '@/components/admin/user-options';

const get = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { get } }));

// Harapan: design/06 §5 baris `admin/users` (cari + filter role), kontrak D-213 (g) (`GET /admin/users?search=&role=&page=`,
// `page` dibuang saat cari/filter berubah), jawaban orchestrator D-214 butir (a) (cari lewat tombol/Enter tanpa debounce,
// filter role langsung; teks baru: "Cari pengguna", "Nama atau nomor HP", "Cari", "Role", "Semua role"), design/04 §2.1
// (label di atas field, tinggi 44px ponsel / 40px) dan pola staff/patients/index (D-132/133) + ReportFilters (D-210).
const ROLES: RoleOption[] = [
    { name: 'patient', label: 'Pasien', assignable: false },
    { name: 'assistant', label: 'Asisten', assignable: true },
    { name: 'doctor', label: 'Dokter', assignable: false },
    { name: 'admin', label: 'Admin', assignable: true },
    { name: 'superadmin', label: 'Superadmin', assignable: true },
];

function query(url: string): Record<string, string> {
    const parsed = new URL(url, 'http://localhost');

    expect(parsed.pathname).toBe('/admin/users');

    return Object.fromEntries(parsed.searchParams);
}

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
    get.mockReset();
    vi.unstubAllGlobals();
});

describe('usersUrl (D-213 g)', () => {
    it('hanya memuat parameter yang terisi; page 1 dan null dibuang', () => {
        expect(query(usersUrl({ search: null, role: null }))).toEqual({});
        expect(query(usersUrl({ search: '', role: null }))).toEqual({});
        expect(query(usersUrl({ search: 'Budi', role: 'assistant' }))).toEqual({
            search: 'Budi',
            role: 'assistant',
        });
        expect(query(usersUrl({ search: 'Budi', role: null }, 1))).toEqual({
            search: 'Budi',
        });
        expect(query(usersUrl({ search: null, role: 'admin' }, 3))).toEqual({
            role: 'admin',
            page: '3',
        });
    });
});

describe('UserFilters (D-214 a)', () => {
    it('label terlihat, placeholder, tombol Cari, dan filter Role dengan "Semua role"', () => {
        render(
            <UserFilters
                filters={{ search: null, role: null }}
                roleOptions={ROLES}
            />,
        );

        const input = screen.getByLabelText(
            'Cari pengguna',
        ) as HTMLInputElement;
        expect(input.getAttribute('type')).toBe('search');
        expect(input.getAttribute('placeholder')).toBe('Nama atau nomor HP');
        expect(input.value).toBe('');
        expect(screen.getByRole('search')).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Cari' })).not.toBeNull();
        expect(screen.getByLabelText('Role').textContent).toBe('Semua role');
    });

    it('nilai awal dari filters: kata kunci di kolom dan role terpilih memakai label server', () => {
        render(
            <UserFilters
                filters={{ search: 'Budi', role: 'assistant' }}
                roleOptions={ROLES}
            />,
        );

        expect(
            (screen.getByLabelText('Cari pengguna') as HTMLInputElement).value,
        ).toBe('Budi');
        expect(screen.getByLabelText('Role').textContent).toBe('Asisten');
    });

    it('Cari (tombol atau Enter) mengirim GET dengan search + role aktif tanpa page, tanpa menunggu ketikan', () => {
        render(
            <UserFilters
                filters={{ search: null, role: 'admin' }}
                roleOptions={ROLES}
            />,
        );

        fireEvent.change(screen.getByLabelText('Cari pengguna'), {
            target: { value: '0812 3456' },
        });
        // Mengetik saja belum mengirim request (tanpa debounce).
        expect(get).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Cari' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({
            search: '0812 3456',
            role: 'admin',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
        });

        fireEvent.submit(screen.getByRole('search'));
        expect(get).toHaveBeenCalledTimes(2);
    });

    it('kolom cari kosong tidak mengirim parameter search', () => {
        render(
            <UserFilters
                filters={{ search: 'Budi', role: null }}
                roleOptions={ROLES}
            />,
        );

        fireEvent.change(screen.getByLabelText('Cari pengguna'), {
            target: { value: '  ' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Cari' }));

        expect(query(get.mock.calls[0][0])).toEqual({});
    });
});
