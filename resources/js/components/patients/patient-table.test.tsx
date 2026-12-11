import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';
import { PatientTable } from '@/components/patients/patient-table';
import type { StaffPatientListItem } from '@/components/patients/patient-options';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/patients' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/patients';
});

afterEach(cleanup);

function renderTable(
    patients: StaffPatientListItem[],
    showLastVisit: boolean,
    paginated: Paginated<StaffPatientListItem> = singlePage(patients),
) {
    return render(
        <PatientTable
            patients={paginated}
            showLastVisit={showLastVisit}
            emptyState={<p data-test="patient-empty">Belum ada pasien.</p>}
        />,
    );
}

function columnTitles(): (string | null)[] {
    return screen
        .getAllByRole('columnheader')
        .map(
            (header) =>
                header.querySelector('button')?.textContent ??
                header.textContent,
        );
}

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

// domains/01-auth-account/ui.md §2 baris `staff/patients/index` (tabel: nama + No. RM, akun), design/04-components/03-tables-lists.md §Tabel dan bingkai gulir (nilai kosong "—"), design/05-ux-writing.md §15.3
// (HP dikelompokkan), kontrak `StaffPatientListResource` D-132 (domains/01-auth-account/backend.md §5), teks D-133 butir 6/7.
const SITI: StaffPatientListItem = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Budi Pemilik Akun',
    account_phone: '6281399990000',
    can_view_detail: true,
    last_visit: {
        started_at: '2026-11-10T02:00:00.000Z',
        timezone: 'Asia/Makassar',
    },
};

const ASING: StaffPatientListItem = {
    id: 9,
    name: 'Pasien Praktik Asing',
    medical_record_number: 'RM-2026-00099',
    phone: null,
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
    can_view_detail: false,
    last_visit: null,
};

describe('PatientTable (D-133 butir 6/7)', () => {
    it('kolom Pasien, Nomor HP, Akun dan aksi; sel berisi nama + No. RM, HP berkelompok, akun + hubungan + HP akun', () => {
        renderTable([SITI], true);

        expect(columnTitles()).toEqual([
            'Pasien',
            'Nomor HP',
            'Akun',
            'Kunjungan terakhir',
            'Aksi',
        ]);

        const row = byTest('patient-7');

        expect(within(row).getByText('Siti Aminah')).not.toBeNull();
        expect(within(row).getByText('RM-2026-00012')).not.toBeNull();
        expect(within(row).getByText('0812 3456 7890')).not.toBeNull();
        expect(
            within(row).getByText('Budi Pemilik Akun (Anak)'),
        ).not.toBeNull();
        expect(within(row).getByText('0813 9999 0000')).not.toBeNull();
    });

    it('keputusan user 23 Nov 2026: nomor HP satu baris di layar md ke atas, layout daftar ponsel tidak berubah', () => {
        renderTable([SITI], true);

        const cell = within(byTest('patient-7'))
            .getByText('0812 3456 7890')
            .closest('td');

        expect(cell?.className).toContain('md:whitespace-nowrap');
        expect(cell?.className).toContain('col-start-1 row-start-2');
    });

    it('D-255, domains/01-auth-account/ui.md §2: kolom Kunjungan terakhir berisi tanggal lengkap zona cabang, "—" bila belum ada atau di luar scope', () => {
        renderTable([SITI, ASING], true);

        expect(
            within(byTest('patient-7')).getByText(/10 November 2026/),
        ).not.toBeNull();
        expect(
            within(byTest('patient-9')).getAllByText('—').length,
        ).toBeGreaterThanOrEqual(2);
    });

    it('jawaban Q2: tanpa hak baca klinis kolom Kunjungan terakhir tidak dirender', () => {
        renderTable([SITI], false);

        expect(screen.queryByText('Kunjungan terakhir')).toBeNull();
        expect(screen.queryByText(/10 November 2026/)).toBeNull();
    });

    it('D-255: memakai komponen tabel bersama (ui/table), tanpa salinan kelas tabel', () => {
        renderTable([SITI], true);

        expect(byTest('patient-table').getAttribute('data-slot')).toBe('table');
        expect(byTest('patient-7').getAttribute('data-slot')).toBe('table-row');
    });

    it('can_view_detail=true: nama menjadi tautan ke staff.patients.show dan ada tombol "Lihat {nama}"', () => {
        renderTable([SITI], true);

        const name = byTest('patient-name-link-7');
        const view = screen.getByRole('link', { name: 'Lihat Siti Aminah' });

        expect(name.getAttribute('href')).toBe('/staff/patients/7');
        expect(view.getAttribute('href')).toBe('/staff/patients/7');
        expect(view.getAttribute('data-test')).toBe('view-patient-7');
        expect(screen.queryByText('Detail tidak tersedia')).toBeNull();
    });

    it('D-271 (5): area klik tautan nama ≥44px di ponsel (min-h-11) dan ≥24px mulai md (min-h-6)', () => {
        renderTable([SITI], true);

        const { className } = byTest('patient-name-link-7');

        expect(className).toContain('min-h-11');
        expect(className).toContain('md:min-h-6');
    });

    it('can_view_detail=false: tanpa tautan atau tombol, sel aksi "Detail tidak tersedia"', () => {
        renderTable([ASING], true);

        const row = byTest('patient-9');

        expect(within(row).queryAllByRole('link')).toHaveLength(0);
        expect(within(row).queryAllByRole('button')).toHaveLength(0);
        expect(within(row).getByText('Pasien Praktik Asing')).not.toBeNull();
        expect(within(row).getByText('Detail tidak tersedia')).not.toBeNull();
    });

    it('tanpa HP pasien → "—"; tanpa akun → "Tanpa akun" (design/04-components/03-tables-lists.md §Tabel dan bingkai gulir nilai kosong "—")', () => {
        renderTable([ASING], false);

        const row = byTest('patient-9');

        expect(within(row).getByText('—')).not.toBeNull();
        expect(within(row).getByText('Tanpa akun')).not.toBeNull();
    });
});

// D-265 (urut kolom di server, pilih baris), D-128/D-132 (urutan tidak boleh membocorkan data klinis), jawaban orchestrator
// jalur D: hanya kolom Pasien yang dapat diurutkan; kolom Kunjungan terakhir tidak.
describe('PatientTable sebagai Data Table (D-265)', () => {
    it('hanya kolom Pasien yang dapat diurutkan; Kunjungan terakhir, Nomor HP, Akun, dan Aksi tidak', () => {
        renderTable([SITI], true);

        const sortButtons = screen.getAllByRole('button', {
            name: /^Urutkan /,
        });

        expect(
            sortButtons.map((button) => button.getAttribute('aria-label')),
        ).toEqual(['Urutkan Pasien']);
        expect(
            screen
                .getByRole('columnheader', { name: /Kunjungan terakhir/ })
                .getAttribute('aria-sort'),
        ).toBeNull();
    });

    it('klik judul Pasien mengurutkan menaik di server (query sort=name&direction=asc)', () => {
        renderTable([SITI], true);

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/patients',
            { sort: 'name', direction: 'asc' },
            expect.anything(),
        );
    });

    it('aria-sort pada th Pasien mengikuti URL, dan kata cari terbawa saat urut', () => {
        pageState.url = '/staff/patients?q=Siti&sort=name&direction=desc';
        renderTable([SITI], true);

        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/patients',
            { q: 'Siti' },
            expect.anything(),
        );
    });

    it('D-271 (4): tanpa kotak pilih dan tanpa ringkasan pilihan (tidak ada aksi massal)', () => {
        renderTable([SITI, ASING], true);

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();
    });

    it('D-291, D-294: lebih dari satu halaman: paginasi "Halaman daftar pasien", rentang "1–10 dari 32" di baris bawah, pindah halaman lewat router.get', () => {
        pageState.url = '/staff/patients?q=siti';
        renderTable([SITI], true, {
            data: [SITI],
            meta: {
                current_page: 1,
                per_page: 10,
                total: 32,
                last_page: 4,
                from: 1,
                to: 10,
            },
            links: { prev: null, next: '/staff/patients?q=siti&page=2' },
        });

        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });

        expect(nav.textContent).not.toContain('dari 32');
        expect(
            byTest('patient-table-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 32');
        expect(within(nav).getByText('Halaman 1 dari 4')).toBeTruthy();

        fireEvent.click(
            within(nav).getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][1]).toEqual({ q: 'siti', page: '2' });
    });

    it('tanpa pasien: slot keadaan kosong tampil di dalam sel tabel (D-273)', () => {
        renderTable([], true);

        expect(screen.getByRole('table')).toBeTruthy();
        expect(byTest('patient-empty').closest('tbody td')).not.toBeNull();
        expect(byTest('patient-empty').textContent).toBe('Belum ada pasien.');
    });

    it('urutan kolom stabil antar-render: mengganti hak klinis menambah/menghapus hanya kolom Kunjungan terakhir', () => {
        const { rerender } = renderTable([SITI], false);
        const without = columnTitles();

        rerender(
            <PatientTable
                patients={singlePage([SITI])}
                showLastVisit
                emptyState={null}
            />,
        );

        expect(without).toEqual(['Pasien', 'Nomor HP', 'Akun', 'Aksi']);
        expect(columnTitles()).toEqual([
            'Pasien',
            'Nomor HP',
            'Akun',
            'Kunjungan terakhir',
            'Aksi',
        ]);
    });
});
