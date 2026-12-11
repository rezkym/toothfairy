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

import { UserFilters } from '@/components/admin/user-filters';
import type { RoleOption } from '@/components/admin/user-options';
import { LIST_SEARCH_DEBOUNCE_MS } from '@/components/list-search';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/admin/users' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url, props: { errors: {} } }),
}));

// Harapan: domains/02-access-organization/ui.md §2.3 baris `admin/users` (cari + filter role), kontrak D-213 (g) (`GET /admin/users?q=&role=`; D-255:
// `search` → `q`; `page` dibuang saat cari/filter berubah), design/04-components/01-buttons-forms.md §3 (tinggi 44px ponsel / 40px) dan pola
// staff/patients/index (D-132/133) + ReportFilters (D-210). Diganti sebagian: D-214 butir (a) "cari lewat tombol/Enter tanpa
// debounce, tombol Cari" → D-287 (cari otomatis 300 ms, Enter langsung, tanpa tombol "Cari"); D-289 (4) (`UserFilters`
// menerima `role` dan membaca `q`/`per_page` dari URL; `usersUrl` dan `UserPagination` dihapus, jadi test `usersUrl` tidak ada
// lagi); D-291 (bar atas: filter "Role: Semua" berlabel di dalam pemicu, tombol "Reset").
const ROLES: RoleOption[] = [
    { name: 'patient', label: 'Pasien', assignable: false },
    { name: 'assistant', label: 'Asisten', assignable: true },
    { name: 'doctor', label: 'Dokter', assignable: false },
    { name: 'admin', label: 'Admin', assignable: true },
    { name: 'superadmin', label: 'Superadmin', assignable: true },
];

beforeEach(() => {
    pageState.url = '/admin/users';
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
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

function wait(ms: number): void {
    act(() => {
        vi.advanceTimersByTime(ms);
    });
}

describe('UserFilters (D-214 a, D-287, D-289, D-291)', () => {
    it('D-287, D-291: bar atas: kolom cari sr-only berplaceholder, filter "Role: Semua"; tanpa tombol Cari dan tanpa tombol Reset bila tidak ada filter', () => {
        render(<UserFilters role={null} roleOptions={ROLES} />);

        const input = screen.getByLabelText(
            'Cari pengguna',
        ) as HTMLInputElement;
        expect(input.getAttribute('type')).toBe('search');
        expect(input.getAttribute('placeholder')).toBe('Nama atau nomor HP');
        expect(input.value).toBe('');
        expect(
            document.querySelector('label[for="user-search"]')?.className,
        ).toContain('sr-only');
        expect(screen.getByRole('search')).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Cari' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();

        const role = screen.getByRole('combobox', { name: 'Role' });
        expect(role.textContent).toBe('Role: Semua');
        expect(role.getAttribute('data-test')).toBe('user-filter-role');
        expect(
            document.querySelector('[data-test="user-filters"]'),
        ).not.toBeNull();
    });

    it('D-289 (4): nilai awal: kata kunci dibaca dari URL, role dari prop memakai label server; tombol Reset tampil', () => {
        pageState.url = '/admin/users?q=Budi&role=assistant';
        render(<UserFilters role="assistant" roleOptions={ROLES} />);

        expect(
            (screen.getByLabelText('Cari pengguna') as HTMLInputElement).value,
        ).toBe('Budi');
        expect(screen.getByRole('combobox', { name: 'Role' }).textContent).toBe(
            'Role: Asisten',
        );
        expect(screen.getByRole('button', { name: 'Reset' })).not.toBeNull();
    });

    it('D-287: mengetik mengirim GET 300 ms kemudian dengan q + role aktif (dari URL) tanpa page, replace', () => {
        vi.useFakeTimers();
        pageState.url = '/admin/users?role=admin&page=4';
        render(<UserFilters role="admin" roleOptions={ROLES} />);

        fireEvent.change(screen.getByLabelText('Cari pengguna'), {
            target: { value: '0812 3456' },
        });
        wait(LIST_SEARCH_DEBOUNCE_MS - 1);
        expect(get).not.toHaveBeenCalled();

        wait(1);

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/admin/users');
        expect(get.mock.calls[0][1]).toEqual({
            q: '0812 3456',
            role: 'admin',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveState: true,
            replace: true,
        });
    });

    it('D-287: Enter mengirim langsung tanpa menunggu jeda', () => {
        render(<UserFilters role={null} roleOptions={ROLES} />);

        fireEvent.change(screen.getByLabelText('Cari pengguna'), {
            target: { value: 'Budi' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][1]).toEqual({ q: 'Budi' });
    });

    it('D-287: kolom cari dikosongkan (spasi) membuang parameter q', () => {
        vi.useFakeTimers();
        pageState.url = '/admin/users?q=Budi';
        render(<UserFilters role={null} roleOptions={ROLES} />);

        fireEvent.change(screen.getByLabelText('Cari pengguna'), {
            target: { value: '  ' },
        });
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(get.mock.calls[0][1]).toEqual({});
    });

    it('D-291: memilih role langsung berlaku: membawa q, jumlah baris, dan urutan dari URL, halaman kembali ke 1', () => {
        pageState.url =
            '/admin/users?q=Budi&per_page=25&sort=name&direction=desc&page=3';
        render(<UserFilters role={null} roleOptions={ROLES} />);

        const trigger = screen.getByRole('combobox', { name: 'Role' });
        fireEvent.keyDown(trigger, { key: 'Enter' });
        fireEvent.keyDown(screen.getByRole('option', { name: 'Dokter' }), {
            key: 'Enter',
        });

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/admin/users');
        expect(get.mock.calls[0][1]).toEqual({
            q: 'Budi',
            per_page: '25',
            sort: 'name',
            direction: 'desc',
            role: 'doctor',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
        });
    });

    it('D-291: pilihan "Semua role" membuang parameter role', () => {
        pageState.url = '/admin/users?role=admin&q=Budi';
        render(<UserFilters role="admin" roleOptions={ROLES} />);

        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Role' }), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: 'Semua role' }), {
            key: 'Enter',
        });

        expect(get.mock.calls[0][1]).toEqual({ q: 'Budi' });
    });

    it('D-291: "Reset" membuang kata cari, role, dan halaman; urutan dan jumlah baris terbawa', () => {
        pageState.url =
            '/admin/users?q=Budi&role=admin&page=2&per_page=25&sort=name&direction=asc';
        render(<UserFilters role="admin" roleOptions={ROLES} />);

        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/admin/users');
        expect(get.mock.calls[0][1]).toEqual({
            per_page: '25',
            sort: 'name',
            direction: 'asc',
        });
        expect(get.mock.calls[0][2]).toMatchObject({ replace: true });
    });
});
