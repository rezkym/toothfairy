import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AdminListSection } from '@/components/admin/admin-list-section';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { LIST_SEARCH_DEBOUNCE_MS } from '@/components/list-search';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: {
        url: '/admin/branches',
        errors: {} as Record<string, string>,
    },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: pageState.url,
        props: { errors: pageState.errors },
    }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

// Harapan: D-255 (kolom cari `q`, paginasi server, state kosong), D-285 (1) dan design/04 §7.7 (`AdminListSection` =
// bar atas + hook + Data Table + kalimat kosong + paginasi; props `list`, `columns`, `getRowId`, bukan lagi `children`/
// `meta`/`links`), design/04 §10 (kosong = satu kalimat, D-273). D-287 (cari otomatis 300 ms, tanpa tombol "Cari"),
// D-288 (tanpa teks jumlah `{id}-count`), D-290 (paginasi selalu tampil), D-291 (bar atas), D-304 (baris bawah
// paginasi).
type Branch = { id: number; name: string };

const columnHelper = createDataTableColumnHelper<Branch>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Nama',
        meta: { testId: 'name' },
    }),
]);

const BRANCHES: Branch[] = [
    { id: 1, name: 'Cabang Melati' },
    { id: 2, name: 'Cabang Mawar' },
];

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

beforeEach(() => {
    pageState.url = '/admin/branches';
    pageState.errors = {};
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

function renderSection(
    overrides: Partial<Parameters<typeof AdminListSection<Branch>>[0]> = {},
) {
    return render(
        <AdminListSection<Branch>
            id="branch"
            data-test="branch-table"
            noun="cabang"
            search={{
                label: 'Cari cabang',
                placeholder: 'Nama atau alamat cabang',
            }}
            url="/admin/branches"
            q={null}
            list={singlePage(BRANCHES)}
            columns={columns}
            getRowId={(branch) => String(branch.id)}
            emptyText="Belum ada cabang."
            paginationLabel="Halaman daftar cabang"
            {...overrides}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('AdminListSection (D-255, D-285)', () => {
    it('D-287, D-288, D-291: kolom cari berlabel sr-only dengan placeholder dan batas 100, di atas tabel; tanpa tombol "Cari" dan tanpa teks jumlah', () => {
        renderSection();

        const input = screen.getByLabelText('Cari cabang') as HTMLInputElement;

        expect(input.getAttribute('placeholder')).toBe(
            'Nama atau alamat cabang',
        );
        expect(input.getAttribute('maxlength')).toBe('100');
        expect(
            document.querySelector('label[for="branch-search"]')?.className,
        ).toContain('sr-only');
        expect(screen.queryByRole('button', { name: 'Cari' })).toBeNull();
        // D-288: `{id}-count` dihapus; jumlah hanya sebagai rentang di baris bawah.
        expect(document.querySelector('[data-test="branch-count"]')).toBeNull();
        expect(
            input.compareDocumentPosition(byTest('branch-table')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('D-285: baris daftar dirender sebagai Data Table (tabel bergaris) dengan data-test dari prop', () => {
        renderSection();

        const table = byTest('branch-table');

        expect(table.tagName).toBe('TABLE');
        expect(
            within(table)
                .getAllByRole('cell')
                .map((cell) => cell.textContent),
        ).toEqual(['Cabang Melati', 'Cabang Mawar']);
    });

    it('D-287: cari mengirim GET ke url dengan q (dipangkas) 300 ms setelah berhenti mengetik, halaman kembali ke 1', () => {
        vi.useFakeTimers();
        pageState.url = '/admin/branches?page=3';
        renderSection();

        fireEvent.change(screen.getByLabelText('Cari cabang'), {
            target: { value: ' melati ' },
        });
        act(() => {
            vi.advanceTimersByTime(LIST_SEARCH_DEBOUNCE_MS - 1);
        });
        expect(get).not.toHaveBeenCalled();

        act(() => {
            vi.advanceTimersByTime(1);
        });

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/admin/branches');
        expect(get.mock.calls[0][1]).toEqual({ q: 'melati' });
        expect(get.mock.calls[0][2]).toMatchObject({ replace: true });
    });

    it('D-273: tabel tetap tampil saat kosong; tanpa q = kalimat kosong, dengan q = kalimat tidak cocok', () => {
        const { rerender } = renderSection({ list: singlePage([]) });

        expect(byTest('branch-table').tagName).toBe('TABLE');
        expect(byTest('branch-empty').closest('tbody td')).not.toBeNull();
        expect(byTest('branch-empty').textContent).toBe('Belum ada cabang.');

        pageState.url = '/admin/branches?q=zzz';
        rerender(
            <AdminListSection<Branch>
                id="branch"
                data-test="branch-table"
                noun="cabang"
                search={{ label: 'Cari cabang', placeholder: 'Nama' }}
                url="/admin/branches"
                q="zzz"
                list={singlePage([])}
                columns={columns}
                getRowId={(branch) => String(branch.id)}
                emptyText="Belum ada cabang."
                paginationLabel="Halaman daftar cabang"
            />,
        );

        expect(byTest('branch-empty').textContent).toBe(
            'Tidak ada cabang yang cocok. Periksa kata kunci.',
        );
    });

    it('kata kunci yang berlaku (q di URL) terisi di kolom cari; D-291: tombol "Reset" tampil hanya saat ada kata cari', () => {
        renderSection();
        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();
        cleanup();

        pageState.url = '/admin/branches?q=zzz';
        renderSection({ q: 'zzz' });

        expect(
            (screen.getByLabelText('Cari cabang') as HTMLInputElement).value,
        ).toBe('zzz');
        expect(screen.getByRole('button', { name: 'Reset' })).toBeTruthy();
    });

    it('galat validasi q dari server tampil di bawah kolom cari (aria-invalid) dan fokus pindah ke kolom', () => {
        pageState.errors = { q: 'Kata kunci terlalu panjang.' };
        renderSection();

        const input = screen.getByLabelText('Cari cabang');

        expect(screen.getByText('Kata kunci terlalu panjang.')).toBeTruthy();
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(document.activeElement).toBe(input);
    });

    it('D-290, D-291, D-294: satu halaman tetap menampilkan rentang "1–2 dari 2" dan paginasi di baris bawah (tombol nonaktif)', () => {
        renderSection();

        expect(
            byTest('branch-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–2 dari 2');
        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar cabang',
        });

        expect(nav.closest('[data-test="branch-pagination"]')).not.toBeNull();
        expect(
            (
                within(nav).getByRole('button', {
                    name: 'Ke halaman berikutnya',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('D-294: lebih dari satu halaman: tombol berikutnya mengirim GET ke url dengan page; rentang di baris bawah', () => {
        const list: Paginated<Branch> = {
            data: BRANCHES,
            meta: {
                current_page: 1,
                per_page: 10,
                last_page: 3,
                from: 1,
                to: 10,
                total: 25,
            },
            links: { prev: null, next: '/admin/branches?page=2' },
        };
        renderSection({ list });

        expect(
            byTest('branch-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 25');

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/admin/branches');
        expect(get.mock.calls[0][1]).toEqual({ page: '2' });
    });
});
