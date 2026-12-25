import {
    cleanup,
    fireEvent,
    render,
    screen,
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

import type { Paginated } from '@/components/paginated';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { staffVisitHistoryItem } from '@/test-support/visits-history/patient-visit-fixture';
import { StaffVisitHistoryTable } from '@/components/visits-history/staff-visit-history-table';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: '/staff/patients/9?tab=visits&q=rina' }),
    Link: ({
        href,
        children,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => get.mockReset());
afterEach(() => cleanup());

function visits(
    data: StaffVisitHistoryItem[],
    meta: Partial<Paginated<unknown>['meta']> = {},
): Paginated<StaffVisitHistoryItem> {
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

function renderTable(paginator: Paginated<StaffVisitHistoryItem>) {
    return render(
        <StaffVisitHistoryTable
            patientId={9}
            visits={paginator}
            emptyState={<p>Belum ada kunjungan untuk Siti Aminah.</p>}
        />,
    );
}

function byTest(id: string): HTMLElement {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
}

// Harapan: domains/06-clinical-records/ui.md §2.8 `staff/patients/show` tab Kunjungan (D-285, D-288, D-289, D-297): wadah `<section>`
// `patient-visit-history` berjudul h2 "Kunjungan" tanpa teks jumlah; Data Table `patient-visit-history-table`; baris
// `patient-visit-history-{id}`; kolom Tanggal (lengkap, zona cabang kunjungan), Dokter, Cabang, "Lihat kunjungan" `h-11 md:h-8`
// → `staff/visits/show`; tanpa isi klinis (D-128/D-132); tanpa urut kolom.
describe('StaffVisitHistoryTable (D-285, D-288, D-289, D-297)', () => {
    it('section berjudul "Kunjungan" (region), tabel dengan kolom Tanggal, Dokter, Cabang, Aksi dan baris <tr>', () => {
        renderTable(
            visits([
                staffVisitHistoryItem(),
                staffVisitHistoryItem({ id: 12 }),
            ]),
        );

        const section = screen.getByRole('region', { name: 'Kunjungan' });
        expect(section.getAttribute('data-test')).toBe('patient-visit-history');
        expect(section.tagName).toBe('SECTION');
        expect(section.querySelector('h2')?.textContent).toBe('Kunjungan');

        const table = byTest('patient-visit-history-table');
        expect(
            [...table.querySelectorAll('thead th')].map(
                (cell) => cell.textContent,
            ),
        ).toEqual(['Tanggal', 'Dokter', 'Cabang', 'Aksi']);
        expect(
            [...table.querySelectorAll('tbody tr')].map((row) => [
                row.tagName,
                row.getAttribute('data-test'),
            ]),
        ).toEqual([
            ['TR', 'patient-visit-history-11'],
            ['TR', 'patient-visit-history-12'],
        ]);
    });

    it('isi baris: tanggal lengkap zona cabang, dokter, cabang; "Lihat kunjungan" ke /staff/visits/{id} h-11 md:h-8', () => {
        renderTable(visits([staffVisitHistoryItem()]));

        const row = within(byTest('patient-visit-history-11'));

        expect(row.getByText('Senin, 10 November 2036')).toBeTruthy();
        expect(row.getByText('drg. Budi')).toBeTruthy();
        expect(row.getByText('Cabang Timur')).toBeTruthy();

        const link = row.getByRole('link', {
            name: 'Lihat kunjungan Senin, 10 November 2036',
        });
        expect(link.getAttribute('href')).toBe('/staff/visits/11');
        expect(link.className).toContain('h-11');
        expect(link.className).toContain('md:h-8');
    });

    it('tanggal memakai zona cabang kunjungan: 2036-11-10 17:30 UTC di Asia/Makassar sudah Selasa 11 November', () => {
        renderTable(
            visits([
                staffVisitHistoryItem({
                    started_at: '2036-11-10T17:30:00.000Z',
                    branch_timezone: 'Asia/Makassar',
                }),
            ]),
        );

        expect(screen.getByText('Selasa, 11 November 2036')).toBeTruthy();
    });

    it('tanpa urut kolom dan tanpa teks jumlah ("1 kunjungan")', () => {
        renderTable(visits([staffVisitHistoryItem()]));

        expect(screen.queryAllByLabelText(/^Urutkan /)).toHaveLength(0);
        expect(screen.queryByText(/^\d+ kunjungan$/)).toBeNull();
    });
});

// Harapan: D-290/D-291/D-294, design/05-ux-writing.md §5: baris bawah paginasi "Halaman kunjungan pasien" (rentang di kiri), selalu tampil;
// kosong di dalam tabel (D-273).
describe('StaffVisitHistoryTable paginasi dan kosong (D-290, D-294)', () => {
    it('rentang baris bawah "11–20 dari 24", paginasi `patient-visit-history-pagination`; pindah halaman ke /staff/patients/9 membawa tab dan q', () => {
        renderTable(
            visits([staffVisitHistoryItem()], {
                current_page: 2,
                last_page: 3,
                from: 11,
                to: 20,
                total: 24,
            }),
        );

        expect(
            byTest('patient-visit-history-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('11–20 dari 24');
        expect(
            screen
                .getByRole('navigation', { name: 'Halaman kunjungan pasien' })
                .closest('[data-test="patient-visit-history-pagination"]'),
        ).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/patients/9',
            { tab: 'visits', q: 'rina', page: '3' },
            expect.anything(),
        );
    });

    it('kosong: kalimat di dalam tabel, judul kolom tetap, paginasi tetap tampil', () => {
        renderTable(visits([]));

        const table = byTest('patient-visit-history-table');

        expect(
            within(table).getByText('Belum ada kunjungan untuk Siti Aminah.'),
        ).toBeTruthy();
        expect(table.querySelectorAll('thead th')).toHaveLength(4);
        expect(byTest('patient-visit-history-pagination')).toBeTruthy();
    });
});
