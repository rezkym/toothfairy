import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type { ComponentProps } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/people' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

// jsdom tidak punya canvas; animasi Lottie (D-305) diganti kotak kosong.
vi.mock('lottie-react', () => ({
    LottieLight: () => <svg data-test="lottie-stub" />,
}));

type Person = { id: number; name: string; status: string };

const SIBLING_ROWS: Person[] = [
    { id: 1, name: 'Siti Aminah', status: 'Terdaftar' },
    { id: 2, name: 'Budi Santoso', status: 'Menunggu' },
];

const columnHelper = createDataTableColumnHelper<Person>();
const columns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Pasien',
        enableSorting: true,
        meta: {
            cell: 'col-start-1 row-start-1 min-w-0',
            head: 'w-1/3',
            testId: 'name',
        },
    }),
    columnHelper.accessor('status', {
        id: 'status',
        header: 'Status',
        enableSorting: true,
        meta: { cell: 'col-start-1 row-start-2' },
    }),
    columnHelper.display({
        id: 'note',
        header: 'Catatan',
        cell: () => '—',
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => (
            <Button type="button" variant="outline" size="sm">
                Lihat {row.original.name}
            </Button>
        ),
        meta: { hideHeader: true, cell: 'col-start-2 row-span-2 row-start-1' },
    }),
]);

type HarnessProps = {
    rows?: Person[];
    paginator?: Pick<Paginated<Person>, 'meta' | 'links'>;
    keys?: { page: string; sort: string; direction: string };
    selectable?: boolean;
    testId?: string;
    pagination?: { label: string; testId?: string };
    showSortSelect?: boolean;
    layout?: 'viewport' | 'container';
    rowClick?: (person: Person) => void;
};

function Harness({
    rows = SIBLING_ROWS,
    paginator,
    keys,
    selectable = true,
    testId = 'people-table',
    pagination,
    showSortSelect,
    layout,
    rowClick,
}: HarnessProps) {
    const table = useDataTable({
        columns,
        rows,
        paginator,
        getRowId: (person) => String(person.id),
        url: '/staff/people',
        keys,
        ...(selectable
            ? { selectable: true, getRowLabel: (person: Person) => person.name }
            : { selectable: false }),
    });

    return (
        <DataTable
            table={table}
            data-test={testId}
            pagination={pagination}
            showSortSelect={showSortSelect}
            layout={layout}
            emptyState={<p data-test="people-empty">Belum ada pasien.</p>}
            rowProps={(person) => ({
                'data-test': `person-${person.id}`,
                interactive: rowClick !== undefined,
                onClick: rowClick && (() => rowClick(person)),
            })}
        />
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function renderAt(url: string, props: HarnessProps = {}) {
    pageState.url = url;

    return render(<Harness {...props} />);
}

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/people';
});

afterEach(() => {
    cleanup();
});

// Harapan: D-265 (Data Table server-driven: urut kolom, pilih baris, kunci query per daftar, data-test dan semantik
// tabel dipertahankan), design/04-components/03-tables-lists.md §Tabel dan bingkai gulir (tabel, ponsel = daftar dua baris), design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal (aria-sort sesuai WCAG,
// target sentuh 44px di ponsel, fokus terlihat), jawaban orchestrator Q1–Q9.
describe('struktur dan semantik', () => {
    it('data-test pada tabel, thead/th scope="col", baris dan sel dari rowProps/meta', () => {
        renderAt('/staff/people');

        const table = byTest('people-table');
        expect(table.tagName).toBe('TABLE');
        expect(table.querySelector('thead')).not.toBeNull();
        expect(
            within(table).getByRole('columnheader', { name: /Pasien/ }),
        ).toHaveProperty('scope', 'col');
        expect(byTest('person-1').tagName).toBe('TR');
        expect(byTest('person-1-name').textContent).toBe('Siti Aminah');
        expect(byTest('person-1-name').tagName).toBe('TD');
    });

    it('meta.cell dan meta.head menjadi kelas td dan th (penempatan sel ponsel tidak ditulis halaman)', () => {
        renderAt('/staff/people');

        expect(byTest('person-1-name').className).toContain(
            'col-start-1 row-start-1 min-w-0',
        );
        expect(
            screen.getByRole('columnheader', { name: /Pasien/ }).className,
        ).toContain('w-1/3');
    });

    it('meta.hideHeader menjadikan judul kolom sr-only tanpa menyembunyikan th', () => {
        renderAt('/staff/people');

        const header = screen.getByRole('columnheader', { name: 'Aksi' });
        expect(header.tagName).toBe('TH');
        expect(header.querySelector('.sr-only')?.textContent).toBe('Aksi');
    });

    it('sel yang tidak punya cell memakai nilai accessor', () => {
        renderAt('/staff/people');

        expect(byTest('person-2-name').textContent).toBe('Budi Santoso');
    });

    it('baris interactive berkelas cursor-pointer dan klik baris memanggil onClick', () => {
        const rowClick = vi.fn();
        renderAt('/staff/people', { rowClick });

        expect(byTest('person-1').className).toContain('cursor-pointer');
        fireEvent.click(byTest('person-1-name'));
        expect(rowClick).toHaveBeenCalledWith(SIBLING_ROWS[0]);
    });
});

// Harapan: D-273 (keadaan kosong tetap berbentuk tabel: judul kolom tetap, satu baris isi berisi pesan halaman;
// menjawab OQ-52). Menggantikan D-265 "slot emptyState menggantikan tabel dan paginasi" (test lama: "tanpa baris: slot
// emptyState tampil, tabel dan paginasi tidak"). D-290: paginasi tampil setiap kali tabel punya paginator (satu halaman,
// nol baris, halaman di luar batas), menggantikan "hanya bila last_page > 1" dari D-273 (2).
describe('keadaan kosong (D-273)', () => {
    const OUT_OF_RANGE_PAGINATOR = {
        meta: {
            current_page: 99,
            per_page: 20,
            last_page: 3,
            from: null,
            to: null,
            total: 41,
        },
        links: { prev: '/staff/people?page=2', next: null },
    };

    it('tanpa baris: tabel dan judul kolom tetap tampil, pesan halaman di dalam satu baris isi', () => {
        renderAt('/staff/people', { rows: [], selectable: false });

        const table = byTest('people-table');
        expect(table.tagName).toBe('TABLE');
        expect(
            within(table)
                .getAllByRole('columnheader')
                .map((header) => header.textContent),
        ).toEqual([
            expect.stringContaining('Pasien'),
            expect.stringContaining('Status'),
            'Catatan',
            'Aksi',
        ]);
        expect(table.querySelectorAll('tbody tr')).toHaveLength(1);
        expect(
            table.querySelector('tbody td [data-test="people-empty"]')
                ?.textContent,
        ).toBe('Belum ada pasien.');
    });

    it('sel pesan menjangkau semua kolom, termasuk kolom pilih bila ada', () => {
        renderAt('/staff/people', { rows: [] });

        const cell = byTest('people-empty').closest('td');
        expect(cell?.getAttribute('colspan')).toBe('5');
        expect(cell?.classList.contains('col-span-full')).toBe(true);
    });

    it('tombol urut di judul kolom tetap ada, tetapi "Urutkan menurut" (ponsel) dan ringkasan pilihan tidak tampil', () => {
        renderAt('/staff/people', { rows: [] });

        expect(
            screen.getByRole('button', { name: 'Urutkan Pasien' }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('combobox', { name: 'Urutkan menurut' }),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="people-table-selection"]'),
        ).toBeNull();
    });

    it('kotak "Pilih semua" di judul tetap ada (kolom sejajar) tetapi nonaktif dan tidak tercentang', () => {
        renderAt('/staff/people', { rows: [] });

        const checkbox = screen.getByRole('checkbox', {
            name: 'Pilih semua baris di halaman ini',
        });
        expect(checkbox.getAttribute('aria-checked')).toBe('false');
        expect(checkbox.hasAttribute('disabled')).toBe(true);
    });

    it('D-290: halaman di luar batas (last_page > 1): paginasi tetap tampil di bawah tabel kosong, tombol maju nonaktif, "Ke halaman terakhir" menjadi jalan kembali', () => {
        renderAt('/staff/people?page=99', {
            rows: [],
            paginator: OUT_OF_RANGE_PAGINATOR,
            pagination: {
                label: 'Halaman daftar pasien',
                testId: 'people-pagination',
            },
        });

        expect(byTest('people-empty')).toBeTruthy();
        const navigation = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });
        expect(
            navigation.closest('[data-test="people-pagination"]'),
        ).not.toBeNull();
        expect(byTest('people-pagination').textContent).toContain('0 dari 41');
        expect(
            (
                within(navigation).getByRole('button', {
                    name: 'Ke halaman berikutnya',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            (
                within(navigation).getByRole('button', {
                    name: 'Ke halaman sebelumnya',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(false);

        // Tanpa nomor halaman (D-304): jalan kembali = "Ke halaman terakhir".
        fireEvent.click(
            within(navigation).getByRole('button', {
                name: 'Ke halaman terakhir',
            }),
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/people');
        // per_page 20 bukan bawaan (10), jadi ikut ditulis ke URL (D-286 (1)).
        expect(get.mock.calls[0][1]).toEqual({ per_page: '20', page: '3' });
    });

    // Jalan kembali di bawah 768px (tombol « » tersembunyi): "Ke halaman sebelumnya" dari halaman di luar batas mendarat di
    // halaman terakhir, karena TanStack `setPageIndex` menjepit indeks ke `pageCount - 1` (`pageCount` = `last_page`)
    // (D-304, tinjauan R1). Perilaku bawaan TanStack; test ini mengunci saja.
    it('D-290, D-304: dari ?page=99 (last_page 12) "Ke halaman sebelumnya" mengirim page=12 (dijepit ke halaman terakhir), jalan kembali di bawah 768px', () => {
        renderAt('/staff/people?page=99', {
            rows: [],
            paginator: {
                meta: {
                    current_page: 99,
                    per_page: 10,
                    last_page: 12,
                    from: null,
                    to: null,
                    total: 112,
                },
                links: { prev: '/staff/people?page=98', next: null },
            },
            pagination: { label: 'Halaman daftar pasien' },
        });

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman sebelumnya' }),
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/people');
        expect(get.mock.calls[0][1]).toEqual({ page: '12' });
    });

    it('D-290: satu halaman (last_page = 1) atau nol baris: paginasi tetap tampil (tombol nonaktif, "0 dari 0"); tanpa paginator: tidak ada paginasi', () => {
        renderAt('/staff/people', {
            rows: [],
            paginator: {
                meta: {
                    current_page: 1,
                    per_page: 10,
                    last_page: 1,
                    from: null,
                    to: null,
                    total: 0,
                },
                links: { prev: null, next: null },
            },
            pagination: {
                label: 'Halaman daftar pasien',
                testId: 'people-pagination',
            },
        });
        const navigation = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });
        for (const name of [
            'Ke halaman pertama',
            'Ke halaman sebelumnya',
            'Ke halaman berikutnya',
            'Ke halaman terakhir',
        ]) {
            expect(
                (
                    within(navigation).getByRole('button', {
                        name,
                    }) as HTMLButtonElement
                ).disabled,
            ).toBe(true);
        }
        expect(byTest('people-pagination').textContent).toContain('0 dari 0');
        expect(byTest('people-pagination').textContent).toContain(
            'Halaman 1 dari 1',
        );

        cleanup();
        renderAt('/staff/people', { rows: [] });
        expect(screen.queryByRole('navigation')).toBeNull();
        expect(document.querySelector('[data-test$="-info"]')).toBeNull();
    });
});

describe('kolom pilih hemat lebar di tabel padat (D-273)', () => {
    it('sel dan judul kolom pilih tanpa padding kanan mulai md: bingkai (2px) dan jarak kolom pertama (4px) tidak membuat tabel 768px bergulir', () => {
        renderAt('/staff/people');

        const headCell = screen
            .getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            })
            .closest('th');
        const bodyCell = screen
            .getByRole('checkbox', { name: 'Pilih Siti Aminah' })
            .closest('td');

        expect(headCell?.classList.contains('md:pr-0')).toBe(true);
        expect(bodyCell?.classList.contains('md:pr-0')).toBe(true);
    });
});

describe('urut kolom', () => {
    it('hanya kolom enableSorting yang berupa tombol "Urutkan {judul}"', () => {
        renderAt('/staff/people');

        expect(
            screen.getByRole('button', { name: 'Urutkan Pasien' }),
        ).toBeTruthy();
        expect(
            screen.getByRole('button', { name: 'Urutkan Status' }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'Urutkan Catatan' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Urutkan Aksi' }),
        ).toBeNull();
    });

    it('aria-sort pada th: none, ascending, descending menurut URL', () => {
        renderAt('/staff/people');
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
        cleanup();

        renderAt('/staff/people?sort=name&direction=asc');
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('ascending');
        expect(
            screen
                .getByRole('columnheader', { name: /Status/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
        cleanup();

        renderAt('/staff/people?sort=name&direction=desc');
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
    });

    it('kolom yang tidak dapat diurutkan tidak punya aria-sort', () => {
        renderAt('/staff/people');

        expect(
            screen
                .getByRole('columnheader', { name: /Catatan/ })
                .hasAttribute('aria-sort'),
        ).toBe(false);
    });

    it('klik pertama → asc lewat router.get dengan preserveState dan preserveScroll', () => {
        renderAt('/staff/people');

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { sort: 'name', direction: 'asc' },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('klik kedua → desc; klik ketiga → sort dan direction dihapus', () => {
        renderAt('/staff/people?sort=name&direction=asc');
        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));
        expect(get).toHaveBeenLastCalledWith(
            '/staff/people',
            { sort: 'name', direction: 'desc' },
            expect.anything(),
        );
        cleanup();

        renderAt('/staff/people?sort=name&direction=desc');
        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));
        expect(get).toHaveBeenLastCalledWith(
            '/staff/people',
            {},
            expect.anything(),
        );
    });

    it('filter lain di URL (date, doctor_id, q) terbawa dan page kembali ke 1', () => {
        renderAt('/staff/people?date=2026-11-20&doctor_id=3&q=siti&page=4');

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Status' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {
                date: '2026-11-20',
                doctor_id: '3',
                q: 'siti',
                sort: 'status',
                direction: 'asc',
            },
            expect.anything(),
        );
    });

    it('kunci query khusus daftar: hanya kunci daftar ini diubah, daftar lain tidak saling mereset', () => {
        const keys = {
            page: 'assistants_page',
            sort: 'assistants_sort',
            direction: 'assistants_direction',
        };
        renderAt(
            '/staff/people?q=a&assistants_page=3&invites_page=2&invites_sort=name&invites_direction=desc',
            { keys },
        );

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {
                q: 'a',
                invites_page: '2',
                invites_sort: 'name',
                invites_direction: 'desc',
                assistants_sort: 'name',
                assistants_direction: 'asc',
            },
            expect.anything(),
        );
    });

    it('aria-sort memakai kunci daftar itu, bukan kunci bawaan', () => {
        const keys = { page: 'p', sort: 's', direction: 'd' };
        renderAt('/staff/people?sort=status&direction=asc&s=name&d=desc', {
            keys,
        });

        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
        expect(
            screen
                .getByRole('columnheader', { name: /Status/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });
});

describe('pengganti urut di ponsel', () => {
    it('tombol urut di th disembunyikan di bawah md; judul tetap terbaca (fokus terlihat tidak hilang)', () => {
        renderAt('/staff/people');

        const button = screen.getByRole('button', { name: 'Urutkan Pasien' });
        expect(button.className).toContain('max-md:hidden');
        expect(button.className).toContain('focus-visible:outline-ring');
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .querySelector('.md\\:hidden')?.textContent,
        ).toBe('Pasien');
    });

    it('select "Urutkan menurut" hanya tampil di bawah md dan ada bila ada kolom dapat diurutkan', () => {
        renderAt('/staff/people');

        const select = screen.getByRole('combobox', {
            name: 'Urutkan menurut',
        });
        expect(select.closest('.md\\:hidden')).not.toBeNull();
    });

    it('showSortSelect={false} menyembunyikan "Urutkan menurut" (halaman dengan dua tabel menampilkannya sekali); bawaan tampil', () => {
        renderAt('/staff/people', { showSortSelect: false });

        expect(
            screen.queryByRole('combobox', { name: 'Urutkan menurut' }),
        ).toBeNull();
        // Tombol urut di judul kolom (≥ md) tetap ada.
        expect(
            screen.getByRole('button', { name: 'Urutkan Pasien' }),
        ).toBeTruthy();
        cleanup();

        renderAt('/staff/people', { showSortSelect: true });

        expect(
            screen.getByRole('combobox', { name: 'Urutkan menurut' }),
        ).toBeTruthy();
    });

    it('menampilkan pilihan saat ini; memilih opsi memakai mekanisme urut yang sama', () => {
        renderAt('/staff/people?sort=name&direction=asc');

        const select = screen.getByRole('combobox', {
            name: 'Urutkan menurut',
        });
        expect(select.textContent).toContain('Pasien, menaik');

        fireEvent.keyDown(select, { key: 'Enter' });
        fireEvent.keyDown(
            screen.getByRole('option', { name: 'Status, menurun' }),
            {
                key: 'Enter',
            },
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { sort: 'status', direction: 'desc' },
            expect.anything(),
        );
    });

    it('opsi "Urutan bawaan" menghapus sort dan direction', () => {
        renderAt('/staff/people?q=a&sort=name&direction=asc');

        const select = screen.getByRole('combobox', {
            name: 'Urutkan menurut',
        });
        fireEvent.keyDown(select, { key: 'Enter' });
        fireEvent.keyDown(
            screen.getByRole('option', { name: 'Urutan bawaan' }),
            {
                key: 'Enter',
            },
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { q: 'a' },
            expect.anything(),
        );
    });
});

describe('pilih baris', () => {
    it('kotak centang header "Pilih semua baris di halaman ini" dan per baris "Pilih {nama}"', () => {
        renderAt('/staff/people');

        expect(
            screen.getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            }),
        ).toBeTruthy();
        expect(
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        ).toBeTruthy();
        expect(
            screen.getByRole('checkbox', { name: 'Pilih Budi Santoso' }),
        ).toBeTruthy();
    });

    it('ringkasan "n dari m baris dipilih" (m = baris halaman ini) mengikuti pilihan', () => {
        renderAt('/staff/people');

        expect(byTest('people-table-selection').textContent).toBe(
            '0 dari 2 baris dipilih',
        );
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        );
        expect(byTest('people-table-selection').textContent).toBe(
            '1 dari 2 baris dipilih',
        );
    });

    it('header memilih dan melepas semua baris halaman ini', () => {
        renderAt('/staff/people');
        const header = screen.getByRole('checkbox', {
            name: 'Pilih semua baris di halaman ini',
        });

        fireEvent.click(header);
        expect(byTest('people-table-selection').textContent).toBe(
            '2 dari 2 baris dipilih',
        );
        expect(header.getAttribute('aria-checked')).toBe('true');

        fireEvent.click(header);
        expect(byTest('people-table-selection').textContent).toBe(
            '0 dari 2 baris dipilih',
        );
    });

    it('pilihan bertahan saat data diperbarui (polling) karena getRowId dari id baris, walau urutan berubah', () => {
        const { rerender } = renderAt('/staff/people');
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Budi Santoso' }),
        );

        rerender(
            <Harness
                rows={[
                    { id: 3, name: 'Citra Dewi', status: 'Baru' },
                    { id: 2, name: 'Budi Santoso', status: 'Dipanggil' },
                    { id: 1, name: 'Siti Aminah', status: 'Terdaftar' },
                ]}
            />,
        );

        expect(
            screen
                .getByRole('checkbox', { name: 'Pilih Budi Santoso' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(byTest('people-table-selection').textContent).toBe(
            '1 dari 3 baris dipilih',
        );
    });

    it('baris yang sudah tidak ada di halaman tidak dihitung', () => {
        const { rerender } = renderAt('/staff/people');
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Budi Santoso' }),
        );

        rerender(<Harness rows={[SIBLING_ROWS[0]]} />);

        expect(byTest('people-table-selection').textContent).toBe(
            '0 dari 1 baris dipilih',
        );
    });

    it('pilihan di-reset saat query URL berubah (pindah halaman, urut, cari)', () => {
        const { rerender } = renderAt('/staff/people');
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        );

        pageState.url = '/staff/people?page=2';
        rerender(<Harness />);

        expect(byTest('people-table-selection').textContent).toBe(
            '0 dari 2 baris dipilih',
        );
        expect(
            screen
                .getByRole('checkbox', { name: 'Pilih Siti Aminah' })
                .getAttribute('aria-checked'),
        ).toBe('false');
    });

    it('klik kotak centang atau areanya TIDAK memicu onClick baris', () => {
        const rowClick = vi.fn();
        renderAt('/staff/people', { rowClick });
        const checkbox = screen.getByRole('checkbox', {
            name: 'Pilih Siti Aminah',
        });

        fireEvent.click(checkbox);
        fireEvent.click(checkbox.closest('td') as HTMLElement);
        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            }),
        );

        expect(rowClick).not.toHaveBeenCalled();
    });

    it('area sentuh checkbox 44px di ponsel dan 40px mulai md, fokus terlihat', () => {
        renderAt('/staff/people');
        const checkbox = screen.getByRole('checkbox', {
            name: 'Pilih Siti Aminah',
        });
        const area = checkbox.parentElement as HTMLElement;

        expect(area.className).toContain('size-11');
        expect(area.className).toContain('md:size-10');
        expect(checkbox.className).toContain('focus-visible:outline-ring');
    });

    it('ponsel: baris menambah satu kolom auto di kanan, sel pilih di kolom terakhir', () => {
        renderAt('/staff/people');

        expect(byTest('person-1').className).toContain(
            'grid-cols-[minmax(0,1fr)_auto_auto]',
        );
        const cell = screen
            .getByRole('checkbox', { name: 'Pilih Siti Aminah' })
            .closest('td') as HTMLElement;
        expect(cell.className).toContain('max-md:-col-start-2');
        expect(cell.className).toContain('max-md:row-start-1');
    });

    it('selectable false: tanpa kotak centang, tanpa ringkasan, tanpa kolom tambahan', () => {
        renderAt('/staff/people', { selectable: false });

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(
            document.querySelector('[data-test="people-table-selection"]'),
        ).toBeNull();
        expect(byTest('person-1').className).not.toContain(
            'grid-cols-[minmax(0,1fr)_auto_auto]',
        );
    });
});

describe('paginasi', () => {
    const paginator = {
        meta: {
            current_page: 2,
            per_page: 20,
            last_page: 3,
            from: 21,
            to: 40,
            total: 55,
        },
        links: {
            prev: '/staff/people?page=1',
            next: '/staff/people?page=3',
        },
    };

    it('D-304, D-331: baris bawah di bawah tabel hanya rentang kiri dan "Halaman x dari y" + empat tombol di kanan; tidak ada "Baris per halaman" di bawah dan tidak ada bar info di atas', () => {
        renderAt('/staff/people?page=2', {
            paginator,
            pagination: {
                label: 'Halaman daftar pasien',
                testId: 'people-pagination',
            },
        });

        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });
        const bottom = byTest('people-pagination');
        expect(bottom.contains(nav)).toBe(true);
        expect(
            bottom.querySelector('[data-slot="pagination-range"]')?.textContent,
        ).toBe('21–40 dari 55');
        // D-331: pemilih jumlah baris pindah ke baris atas tabel.
        expect(bottom.textContent).not.toContain('Baris per halaman');
        expect(bottom.querySelector('[role="combobox"]')).toBeNull();
        expect(
            nav.querySelector('[data-slot="pagination-page"]')?.textContent,
        ).toBe('Halaman 2 dari 3');
        // Seluruh baris bawah di bawah tabel; bar info (`{tabel}-info`) tidak ada lagi.
        expect(
            byTest('people-table').compareDocumentPosition(bottom) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(document.querySelector('[data-test$="-info"]')).toBeNull();
        expect(
            document.querySelectorAll('[data-slot="pagination-range"]'),
        ).toHaveLength(1);
    });

    it('D-304: tanpa testId, data-test baris bawah = "{data-test tabel}-pagination"', () => {
        renderAt('/staff/people?page=2', {
            paginator,
            pagination: { label: 'Halaman daftar pasien' },
        });

        expect(
            byTest('people-table-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('21–40 dari 55');
    });

    it('D-294, D-304: tombol paginasi mengirim halaman lewat router.get (bukan tautan); berikutnya, sebelumnya, pertama, terakhir', () => {
        renderAt('/staff/people?page=2&q=siti', {
            paginator,
            pagination: { label: 'Halaman daftar pasien' },
        });
        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });

        expect(within(nav).queryAllByRole('link')).toHaveLength(0);

        fireEvent.click(
            within(nav).getByRole('button', { name: 'Ke halaman berikutnya' }),
        );
        // per_page 20 bukan bawaan (10), jadi ikut ditulis ke URL dan terbawa pindah halaman (D-286 (1)).
        expect(get.mock.calls[0][1]).toEqual({
            q: 'siti',
            per_page: '20',
            page: '3',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveState: true,
            preserveScroll: true,
        });

        fireEvent.click(
            within(nav).getByRole('button', { name: 'Ke halaman pertama' }),
        );
        // Halaman 1 tidak ditulis ke URL.
        expect(get.mock.calls[1][1]).toEqual({ q: 'siti', per_page: '20' });
    });

    it('tanpa paginator atau tanpa prop pagination: tidak ada paginasi (antrean)', () => {
        renderAt('/staff/people');
        expect(screen.queryByRole('navigation')).toBeNull();
        cleanup();

        renderAt('/staff/people', { paginator });
        expect(screen.queryByRole('navigation')).toBeNull();
    });
});

// Harapan: D-304 (3): baris atas tabel hanya berisi "Urutkan menurut" (ponsel) dan ringkasan pilihan; tanpa wadah kosong yang
// memakan jarak. Ringkasan di atas hanya pada tabel berpaginasi; antrean (tanpa paginator) tetap di bawah tabel.
describe('baris atas tabel (D-304 (3))', () => {
    const paginator = {
        meta: {
            current_page: 1,
            per_page: 10,
            last_page: 2,
            from: 1,
            to: 2,
            total: 12,
        },
        links: { prev: null, next: '/staff/people?page=2' },
    };
    const pagination = { label: 'Halaman daftar pasien' };

    function top(): HTMLElement | null {
        return document.querySelector<HTMLElement>(
            '[data-slot="data-table-top"]',
        );
    }

    it('tabel berpaginasi berkotak pilih: ringkasan dan "Urutkan menurut" di baris atas, di atas tabel', () => {
        renderAt('/staff/people', { paginator, pagination });

        expect(top()).not.toBeNull();
        expect(top()?.textContent).toContain('0 dari 2 baris dipilih');
        expect(
            top()?.querySelector('[role="combobox"]')?.textContent,
        ).toContain('Urutan bawaan');
        expect(
            top()!.compareDocumentPosition(byTest('people-table')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(document.querySelector('[data-test$="-info"]')).toBeNull();
    });

    it('tanpa kotak pilih: baris atas memuat "Urutkan menurut" (hanya ponsel) dan "Baris per halaman", tanpa ringkasan (D-331)', () => {
        renderAt('/staff/people', {
            paginator,
            pagination,
            selectable: false,
        });

        expect(top()).not.toBeNull();
        expect(top()?.textContent).not.toContain('baris dipilih');
        expect(
            within(top()!)
                .getByRole('combobox', { name: 'Urutkan menurut' })
                .closest('.md\\:hidden'),
        ).not.toBeNull();
        expect(
            within(top()!).getByLabelText('Baris per halaman'),
        ).not.toBeNull();
    });

    it('dengan ringkasan pilihan: ringkasan di baris sendiri tepat di atas tabel, sesudah kontrol (D-331)', () => {
        renderAt('/staff/people', { paginator, pagination });

        const summary = byTest('people-table-selection');
        const perPage = within(top()!).getByLabelText('Baris per halaman');

        expect(top()?.contains(summary)).toBe(true);
        expect(
            perPage.compareDocumentPosition(summary) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('tanpa baris atau showSortSelect false: baris atas tetap dirender karena memuat "Baris per halaman", tanpa "Urutkan menurut" (D-331)', () => {
        renderAt('/staff/people', { paginator, pagination, rows: [] });
        expect(top()).not.toBeNull();
        expect(
            within(top()!).getByLabelText('Baris per halaman'),
        ).not.toBeNull();
        expect(
            within(top()!).queryByRole('combobox', {
                name: 'Urutkan menurut',
            }),
        ).toBeNull();
        cleanup();

        renderAt('/staff/people', {
            paginator,
            pagination,
            selectable: false,
            showSortSelect: false,
        });
        expect(top()).not.toBeNull();
        expect(
            within(top()!).queryByRole('combobox', {
                name: 'Urutkan menurut',
            }),
        ).toBeNull();
        expect(
            within(top()!).getByLabelText('Baris per halaman'),
        ).not.toBeNull();
    });

    it('antrean (tanpa paginator): ringkasan tetap di bawah tabel, "Urutkan menurut" di atas tanpa baris atas', () => {
        renderAt('/staff/people', {});

        expect(top()).toBeNull();
        expect(
            byTest('people-table').compareDocumentPosition(
                byTest('people-table-selection'),
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });
});

// Harapan: D-331 (keputusan user 2 Des 2026): "Baris per halaman" ada di baris atas tabel, di kiri (urutan DOM: "Urutkan
// menurut" hanya ponsel, lalu "Baris per halaman"); mengganti nilainya mengirim per_page dan kembali ke halaman 1 (perilaku
// lama D-286, D-304). Halaman dengan beberapa tabel: tiap tabel punya pemilihnya sendiri dengan kunci daftarnya.
describe('baris per halaman di baris atas tabel (D-331)', () => {
    const paginator = {
        meta: {
            current_page: 3,
            per_page: 10,
            last_page: 5,
            from: 21,
            to: 30,
            total: 46,
        },
        links: { prev: null, next: null },
    };
    const pagination = { label: 'Halaman daftar pasien' };

    function top(): HTMLElement {
        return document.querySelector<HTMLElement>(
            '[data-slot="data-table-top"]',
        )!;
    }

    function pick(scope: HTMLElement, option: string): void {
        fireEvent.keyDown(within(scope).getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: option }), {
            key: 'Enter',
        });
    }

    it('"Baris per halaman" ada di baris atas, di atas tabel, dan tidak ada di baris bawah', () => {
        renderAt('/staff/people?page=3', {
            paginator,
            pagination: { ...pagination, testId: 'people-pagination' },
        });

        const perPage = within(top()).getByLabelText('Baris per halaman');

        expect(
            perPage.compareDocumentPosition(byTest('people-table')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            within(byTest('people-pagination')).queryByLabelText(
                'Baris per halaman',
            ),
        ).toBeNull();
        expect(screen.getAllByLabelText('Baris per halaman')).toHaveLength(1);
    });

    it('urutan DOM di baris atas: "Urutkan menurut" (ponsel) lalu "Baris per halaman"', () => {
        renderAt('/staff/people?page=3', { paginator, pagination });

        const sort = within(top()).getByRole('combobox', {
            name: 'Urutkan menurut',
        });
        const perPage = within(top()).getByLabelText('Baris per halaman');

        expect(
            sort.compareDocumentPosition(perPage) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('mengganti nilainya mengirim per_page dan kembali ke halaman 1 (kunci lain terbawa)', () => {
        renderAt('/staff/people?page=3&q=siti', { paginator, pagination });

        pick(top(), '25');

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { q: 'siti', per_page: '25' },
            { preserveState: true, preserveScroll: true },
        );
    });

    it('antrean (tanpa paginator) tidak punya "Baris per halaman"', () => {
        renderAt('/staff/people', {});

        expect(screen.queryByLabelText('Baris per halaman')).toBeNull();
    });

    it('halaman multi-tabel: tiap tabel punya "Baris per halaman" sendiri dengan kunci daftarnya', () => {
        const first = {
            page: 'first_page',
            sort: 'first_sort',
            direction: 'first_direction',
            perPage: 'first_per_page',
        };
        const second = {
            page: 'second_page',
            sort: 'second_sort',
            direction: 'second_direction',
            perPage: 'second_per_page',
        };
        pageState.url = '/staff/people?first_page=2&second_per_page=20';
        render(
            <>
                <Harness
                    testId="first-table"
                    keys={first}
                    paginator={paginator}
                    pagination={{ label: 'Halaman daftar pertama' }}
                />
                <Harness
                    testId="second-table"
                    keys={second}
                    paginator={paginator}
                    pagination={{ label: 'Halaman daftar kedua' }}
                />
            </>,
        );

        const scopes = Array.from(
            document.querySelectorAll<HTMLElement>(
                '[data-slot="data-table-top"]',
            ),
        );
        expect(scopes).toHaveLength(2);
        expect(screen.getAllByLabelText('Baris per halaman')).toHaveLength(2);

        pick(scopes[0], '25');
        expect(get).toHaveBeenLastCalledWith(
            '/staff/people',
            { second_per_page: '20', first_per_page: '25' },
            expect.anything(),
        );

        pick(scopes[1], '40');
        expect(get).toHaveBeenLastCalledWith(
            '/staff/people',
            { first_page: '2', second_per_page: '40' },
            expect.anything(),
        );
    });

    it('mode container (D-330): baris atas memakai varian @table: (bukan md:) untuk "Urutkan menurut"; pemilih jumlah baris tetap ada', () => {
        renderAt('/staff/people', {
            paginator,
            pagination,
            layout: 'container',
        });

        expect(top().className).not.toMatch(/(^|\s)md:/);
        expect(
            within(top()).getByLabelText('Baris per halaman'),
        ).not.toBeNull();
    });
});

describe('dua tabel pada satu halaman', () => {
    const OTHER_ROWS: Person[] = [
        { id: 11, name: 'Dewi Lestari', status: 'Terdaftar' },
        { id: 12, name: 'Eko Prasetyo', status: 'Menunggu' },
    ];

    it('kunci query sama, satu paginator: urut mengikuti URL bersama, pilihan terpisah', () => {
        pageState.url = '/staff/people?sort=name&direction=asc';
        render(
            <>
                <Harness testId="priority-table" />
                <Harness
                    testId="other-table"
                    rows={OTHER_ROWS}
                    paginator={{
                        meta: { last_page: 2, from: 1, to: 2, total: 3 },
                        links: { prev: null, next: '/staff/people?page=2' },
                    }}
                    pagination={{ label: 'Halaman daftar lain' }}
                />
            </>,
        );

        const first = within(byTest('priority-table'));
        const second = within(byTest('other-table'));
        expect(
            first
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('ascending');
        expect(
            second
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('ascending');
        expect(screen.getAllByRole('navigation')).toHaveLength(1);

        fireEvent.click(
            first.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        );
        expect(byTest('priority-table-selection').textContent).toBe(
            '1 dari 2 baris dipilih',
        );
        expect(byTest('other-table-selection').textContent).toBe(
            '0 dari 2 baris dipilih',
        );

        fireEvent.click(second.getByRole('button', { name: 'Urutkan Pasien' }));
        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            { sort: 'name', direction: 'desc' },
            expect.anything(),
        );
    });

    it('dua kumpulan kunci (assistants_*, invites_*): mengurutkan satu daftar tidak mereset daftar lain', () => {
        const assistants = {
            page: 'assistants_page',
            sort: 'assistants_sort',
            direction: 'assistants_direction',
        };
        const invites = {
            page: 'invites_page',
            sort: 'invites_sort',
            direction: 'invites_direction',
        };
        pageState.url =
            '/staff/people?assistants_page=2&assistants_sort=name&assistants_direction=asc&invites_page=3';
        render(
            <>
                <Harness testId="assistant-table" keys={assistants} />
                <Harness testId="invite-table" keys={invites} />
            </>,
        );

        expect(
            within(byTest('assistant-table'))
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('ascending');
        expect(
            within(byTest('invite-table'))
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('none');

        fireEvent.click(
            within(byTest('invite-table')).getByRole('button', {
                name: 'Urutkan Status',
            }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/people',
            {
                assistants_page: '2',
                assistants_sort: 'name',
                assistants_direction: 'asc',
                invites_sort: 'status',
                invites_direction: 'asc',
            },
            expect.anything(),
        );
    });
});

// Harapan: D-330 (opsi `layout="container"`: bentuk ringkas mengikuti lebar kolom DataTable, bukan lebar layar; tanpa opsi
// semua kelas tetap seperti D-255/D-265/D-304).
describe('layout container (D-330)', () => {
    const paginator = {
        meta: {
            current_page: 2,
            per_page: 10,
            last_page: 3,
            from: 11,
            to: 20,
            total: 25,
        },
        links: { prev: null, next: null },
    };
    const pagination = { label: 'Halaman daftar pasien' };

    function root(): HTMLElement {
        return byTest('people-table').closest('.space-y-3') as HTMLElement;
    }

    function tokensOf(element: Element): string[] {
        return [element, ...Array.from(element.querySelectorAll('*'))].flatMap(
            (node) => Array.from(node.classList),
        );
    }

    it('tanpa opsi: akar bukan container dan tidak ada kelas container di seluruh DataTable', () => {
        renderAt('/staff/people?page=2', {
            paginator,
            pagination,
            selectable: false,
        });

        expect(root().classList.contains('@container')).toBe(false);
        expect(
            tokensOf(root()).filter((token) => token.startsWith('@')),
        ).toEqual([]);
        expect(byTest('people-table').classList.contains('md:table')).toBe(
            true,
        );
    });

    it('layout "container": akar menjadi container query dan tabel, judul, dan sel memakai `@table:` tanpa `md:`', () => {
        renderAt('/staff/people?page=2', {
            paginator,
            pagination,
            selectable: false,
            layout: 'container',
        });

        expect(root().classList.contains('@container')).toBe(true);
        const table = byTest('people-table');
        // Tombol "Lihat ..." (Button kit) dan Select kit boleh membawa kelas `md:` miliknya sendiri; yang diuji hanya bagian tabel.
        for (const element of Array.from(
            table.querySelectorAll(
                '[data-slot="table"], thead, tbody, tr, th, td',
            ),
        ).concat(table)) {
            expect(
                Array.from(element.classList).filter((token) =>
                    /^(md|lg|max-md):/.test(token),
                ),
            ).toEqual([]);
        }
        expect(table.classList.contains('@table:table')).toBe(true);
        expect(byTest('person-1').classList.contains('@table:table-row')).toBe(
            true,
        );
    });

    it('layout "container": tombol urut di judul tersembunyi di bawah ambang, judul teks tampil di bawah ambang, "Urutkan menurut" hanya di bawah ambang', () => {
        renderAt('/staff/people', { layout: 'container' });

        const button = screen.getByRole('button', { name: 'Urutkan Pasien' });
        expect(button.classList.contains('@max-table:hidden')).toBe(true);
        expect(button.classList.contains('max-md:hidden')).toBe(false);
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .querySelector('.\\@table\\:hidden')?.textContent,
        ).toBe('Pasien');
        const select = screen.getByRole('combobox', {
            name: 'Urutkan menurut',
        });
        expect(select.closest('.\\@table\\:hidden')).not.toBeNull();
        expect(select.closest('.md\\:hidden')).toBeNull();
    });

    it('layout "container": baris atas memakai `@table:` (bukan `md:`) dan tetap tampil di atas ambang karena memuat "Baris per halaman" (D-331)', () => {
        renderAt('/staff/people?page=2', {
            paginator,
            pagination,
            selectable: false,
            layout: 'container',
        });

        const top = document.querySelector<HTMLElement>(
            '[data-slot="data-table-top"]',
        ) as HTMLElement;
        expect(
            Array.from(top.classList).filter((token) =>
                /^(md|lg|max-md):/.test(token),
            ),
        ).toEqual([]);
        expect(top.classList.contains('@table:hidden')).toBe(false);
        expect(top.classList.contains('md:hidden')).toBe(false);
        expect(within(top).getByLabelText('Baris per halaman')).not.toBeNull();
    });

    it('layout "container": baris bawah paginasi selalu dua baris (tanpa pola satu baris `md:`), « » tetap mulai 768px', () => {
        renderAt('/staff/people?page=2', {
            paginator,
            pagination,
            selectable: false,
            layout: 'container',
        });

        const bar = byTest('people-table-pagination');
        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });

        // D-331: tanpa "Baris per halaman" di bawah, baris bawah = rentang lalu nav (tanpa kelompok pembungkus).
        expect(bar.children).toHaveLength(2);
        expect(bar.children[1]).toBe(nav);
        expect(nav.classList.contains('md:w-auto')).toBe(false);
        expect(nav.classList.contains('w-full')).toBe(true);
        expect(
            screen
                .getByRole('button', { name: 'Ke halaman pertama' })
                .classList.contains('md:inline-flex'),
        ).toBe(true);
    });

    it('tanpa opsi: baris bawah paginasi tetap pola D-304 (satu baris mulai 768px)', () => {
        renderAt('/staff/people?page=2', { paginator, pagination });

        const bar = byTest('people-table-pagination');
        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });
        // D-331: satu baris mulai 768px: rentang di kiri, nav (halaman + tombol) di kanan, tanpa kelompok pembungkus.
        expect(bar.children).toHaveLength(2);
        expect(bar.children[1]).toBe(nav);
        expect(nav.classList.contains('md:w-auto')).toBe(true);
        expect(nav.classList.contains('md:justify-end')).toBe(true);
    });
});

// Harapan: D-305 (animasi Lottie dekoratif di atas kalimat kosong, semua Data Table termasuk tanpa paginator; tabel berisi
// tidak memakainya) dan D-240 (1) (gerak berkurang tidak diterapkan).
describe('animasi tabel kosong (D-305)', () => {
    const ANIMATION = '[data-slot="table-empty-animation"]';

    it('tabel kosong: animasi dekoratif aria-hidden tampil, kalimat kosong tetap ada', async () => {
        renderAt('/staff/people', { rows: [], selectable: false });

        await waitFor(() => byTest('lottie-stub'));
        const animation = document.querySelector(ANIMATION);
        expect(animation?.getAttribute('aria-hidden')).toBe('true');
        expect(animation?.className).toContain('size-28');
        expect(animation?.className).toContain('md:size-36');
        expect(byTest('people-empty').textContent).toBe('Belum ada pasien.');
    });

    it('tabel berisi: tidak ada animasi', () => {
        renderAt('/staff/people');

        expect(document.querySelector(ANIMATION)).toBeNull();
    });

    it('tabel kosong tanpa paginator (pola antrean): animasi tetap tampil', async () => {
        renderAt('/staff/people', {
            rows: [],
            selectable: false,
            paginator: undefined,
        });

        await waitFor(() => byTest('lottie-stub'));
        expect(document.querySelector(ANIMATION)).not.toBeNull();
    });
});
