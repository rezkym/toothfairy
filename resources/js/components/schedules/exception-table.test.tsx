import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { Paginated } from '@/components/paginated';
import { ExceptionTable } from '@/components/schedules/exception-table';
import type {
    ScheduleDoctor,
    ScheduleException,
} from '@/components/schedules/schedule-options';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: '/staff/schedules?tab=exceptions&q=libur' }),
}));

beforeEach(() => {
    get.mockReset();
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});
afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const DOCTOR_RINA: ScheduleDoctor = {
    id: 3,
    display_name: 'drg. Rina',
    branches: [{ id: 1, name: 'Cabang Utama', timezone: 'Asia/Jakarta' }],
    late_after_minutes: null,
    late_tolerance_last_change: null,
    late_tolerance_applies_to_other_branches: false,
    late_tolerance_limit_minutes: null,
};

const DOCTOR_BUDI: ScheduleDoctor = {
    ...DOCTOR_RINA,
    id: 4,
    display_name: 'drg. Budi',
    branches: [{ id: 2, name: 'Cabang Timur', timezone: 'Asia/Makassar' }],
};

function exception(
    overrides: Partial<ScheduleException> = {},
): ScheduleException {
    return {
        id: 21,
        doctor_id: 3,
        branch_id: 1,
        date: '2036-11-10',
        reason: 'Cuti bersama',
        ...overrides,
    };
}

function exceptions(
    data: ScheduleException[],
    meta: Partial<Paginated<unknown>['meta']> = {},
): Paginated<ScheduleException> {
    return {
        data,
        meta: {
            current_page: 1,
            last_page: 1,
            per_page: 10,
            from: data.length === 0 ? null : 1,
            to: data.length === 0 ? null : data.length,
            total: data.length,
            ...meta,
        },
        links: { prev: null, next: null },
    };
}

function renderTable(
    paginator: Paginated<ScheduleException>,
    doctors: ScheduleDoctor[] = [DOCTOR_RINA],
    onEdit = vi.fn(),
) {
    render(
        <ExceptionTable
            exceptions={paginator}
            doctors={doctors}
            onEdit={onEdit}
            emptyState={<p>Belum ada pengecualian jadwal.</p>}
        />,
    );

    return { onEdit };
}

function byTest(id: string): HTMLElement {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
}

function headings(): (string | null)[] {
    return [...byTest('exception-table').querySelectorAll('thead th')].map(
        (cell) => cell.textContent,
    );
}

// Harapan: domains/03-schedule-sessions/ui.md §2 `staff/schedules/index` (D-285, D-289, D-299 j1): pengecualian = Data Table `exception-table` (bukan
// daftar baris `exception-list`); kolom Tanggal (lengkap), Alasan (`ExpandableText`; "Tanpa alasan" bila kosong), Cabang,
// Dokter (hanya bila lebih dari satu dokter), "Ubah" per baris; baris `exception-{id}`; tanpa urut kolom.
describe('ExceptionTable (D-285, D-289, D-299 j1)', () => {
    it('wadah `exception-table` berupa <table> (nama lama `exception-list` tidak ada) dengan baris <tr> exception-{id}', () => {
        renderTable(exceptions([exception(), exception({ id: 22 })]));

        expect(byTest('exception-table').tagName).toBe('TABLE');
        expect(byTest('exception-list')).toBeNull();
        expect(
            [...byTest('exception-table').querySelectorAll('tbody tr')].map(
                (row) => [row.tagName, row.getAttribute('data-test')],
            ),
        ).toEqual([
            ['TR', 'exception-21'],
            ['TR', 'exception-22'],
        ]);
    });

    it('satu dokter: kolom Tanggal, Alasan, Cabang, Aksi (tanpa kolom Dokter)', () => {
        renderTable(exceptions([exception()]));

        expect(headings()).toEqual(['Tanggal', 'Alasan', 'Cabang', 'Aksi']);
    });

    it('lebih dari satu dokter: kolom Dokter ikut tampil dengan nama dokter pemilik pengecualian', () => {
        renderTable(exceptions([exception({ doctor_id: 4, branch_id: 2 })]), [
            DOCTOR_RINA,
            DOCTOR_BUDI,
        ]);

        expect(headings()).toEqual([
            'Tanggal',
            'Alasan',
            'Cabang',
            'Dokter',
            'Aksi',
        ]);

        const row = within(byTest('exception-21'));
        expect(row.getByText('drg. Budi')).toBeTruthy();
        expect(row.getByText('Cabang Timur')).toBeTruthy();
    });

    it('isi baris: tanggal lengkap, alasan, cabang', () => {
        renderTable(exceptions([exception()]));

        const row = within(byTest('exception-21'));

        expect(row.getByText('Senin, 10 November 2036')).toBeTruthy();
        expect(row.getByText('Cuti bersama')).toBeTruthy();
        expect(row.getByText('Cabang Utama')).toBeTruthy();
    });

    it('alasan kosong: "Tanpa alasan"', () => {
        renderTable(exceptions([exception({ reason: null })]));

        expect(
            within(byTest('exception-21')).getByText('Tanpa alasan'),
        ).toBeTruthy();
    });

    it('"Ubah" per baris (edit-exception-{id}) memanggil onEdit(id) dan bernama aksesibel memuat tanggal', () => {
        const { onEdit } = renderTable(exceptions([exception()]));

        const button = byTest('edit-exception-21');
        expect(button.textContent).toBe('Ubah');
        expect(button.getAttribute('aria-label')).toBe(
            'Ubah pengecualian Senin, 10 November 2036',
        );

        fireEvent.click(button);

        expect(onEdit).toHaveBeenCalledWith(21);
    });

    it('tanpa urut kolom', () => {
        renderTable(exceptions([exception()]));

        expect(screen.queryAllByLabelText(/^Urutkan /)).toHaveLength(0);
    });
});

// Harapan: D-286 (4), D-290, D-294, design/04-components/04-data-table.md §Pemakaian dan fitur, design/05-ux-writing.md §5: kunci `exceptions_page`/`exceptions_per_page`; baris bawah
// paginasi "Halaman daftar pengecualian" (`exception-pagination`, rentang di kiri), selalu tampil; kosong di dalam tabel
// (D-273).
describe('ExceptionTable paginasi dan kosong (D-286 (4), D-290, D-294)', () => {
    it('rentang baris bawah "1–10 dari 24"; pindah halaman memakai exceptions_page dan membawa tab dan q', () => {
        renderTable(
            exceptions([exception()], {
                last_page: 3,
                from: 1,
                to: 10,
                total: 24,
            }),
        );

        expect(
            byTest('exception-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 24');
        expect(
            screen
                .getByRole('navigation', {
                    name: 'Halaman daftar pengecualian',
                })
                .closest('[data-test="exception-pagination"]'),
        ).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/schedules',
            { tab: 'exceptions', q: 'libur', exceptions_page: '2' },
            expect.anything(),
        );
    });

    it('jumlah baris memakai exceptions_per_page', () => {
        renderTable(
            exceptions([exception()], {
                last_page: 3,
                from: 1,
                to: 10,
                total: 24,
            }),
        );

        fireEvent.keyDown(screen.getByLabelText('Baris per halaman'), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: '20' }), {
            key: 'Enter',
        });

        expect(get).toHaveBeenCalledWith(
            '/staff/schedules',
            { tab: 'exceptions', q: 'libur', exceptions_per_page: '20' },
            expect.anything(),
        );
    });

    it('kosong: kalimat di dalam tabel, judul kolom tetap, baris bawah paginasi ("0 dari 0") tetap tampil', () => {
        renderTable(exceptions([]));

        const table = byTest('exception-table');

        expect(
            within(table).getByText('Belum ada pengecualian jadwal.'),
        ).toBeTruthy();
        expect(headings()).toEqual(['Tanggal', 'Alasan', 'Cabang', 'Aksi']);
        expect(
            byTest('exception-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('0 dari 0');
        expect(byTest('exception-pagination')).toBeTruthy();
    });
});
