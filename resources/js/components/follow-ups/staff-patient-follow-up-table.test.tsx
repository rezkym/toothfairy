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

import type { StaffPatientFollowUp } from '@/components/follow-ups/follow-up';
import { staffPatientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { StaffPatientFollowUpTable } from '@/components/follow-ups/staff-patient-follow-up-table';
import type { Paginated } from '@/components/paginated';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: '/staff/patients/9?tab=follow-ups&q=rina',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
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

function followUps(
    data: StaffPatientFollowUp[],
    meta: Partial<Paginated<unknown>['meta']> = {},
): Paginated<StaffPatientFollowUp> {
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

function renderTable(paginator: Paginated<StaffPatientFollowUp>) {
    return render(
        <StaffPatientFollowUpTable
            patientId={9}
            followUps={paginator}
            emptyState={<p>Jadwal kontrol tidak ditemukan.</p>}
        />,
    );
}

function byTest(id: string): HTMLElement {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
}

// Harapan: domains/06-clinical-records/ui.md §2.8 `staff/patients/show` tab Kontrol (D-285, D-288, D-289, D-297, D-299 j8): `<section>`
// `staff-follow-up-list` berjudul h2 "Jadwal kontrol" tanpa teks jumlah; Data Table `staff-follow-up-table`; baris
// `staff-follow-up-{id}`; kolom Tanggal kontrol ("Tanpa tanggal kontrol" bila kosong), Status, Saran kontrol utuh ("—" bila
// kosong), Kunjungan (asal dan dokternya), "Lihat kunjungan" ke tab Kontrol kunjungan (`follow-up-visit-{id}`, `h-11 md:h-8`);
// hanya-baca; tanpa urut kolom.
describe('StaffPatientFollowUpTable (D-285, D-288, D-289, D-297)', () => {
    it('section "Jadwal kontrol" (region), tabel dengan kolom Tanggal kontrol, Status, Saran kontrol, Kunjungan, Aksi dan baris <tr>', () => {
        renderTable(
            followUps([
                staffPatientFollowUp(),
                staffPatientFollowUp({ id: 5 }),
            ]),
        );

        const section = screen.getByRole('region', { name: 'Jadwal kontrol' });
        expect(section.getAttribute('data-test')).toBe('staff-follow-up-list');
        expect(section.querySelector('h2')?.textContent).toBe('Jadwal kontrol');

        const table = byTest('staff-follow-up-table');
        expect(
            [...table.querySelectorAll('thead th')].map(
                (cell) => cell.textContent,
            ),
        ).toEqual([
            'Tanggal kontrol',
            'Status',
            'Saran kontrol',
            'Kunjungan',
            'Aksi',
        ]);
        expect(
            [...table.querySelectorAll('tbody tr')].map((row) => [
                row.tagName,
                row.getAttribute('data-test'),
            ]),
        ).toEqual([
            ['TR', 'staff-follow-up-4'],
            ['TR', 'staff-follow-up-5'],
        ]);
    });

    it('isi baris: tanggal kontrol lengkap, status, saran utuh, "Kunjungan {tanggal} · {dokter}"', () => {
        renderTable(followUps([staffPatientFollowUp()]));

        const row = within(byTest('staff-follow-up-4'));

        expect(row.getByText('Selasa, 18 November 2036')).toBeTruthy();
        expect(row.getByText('Terjadwal')).toBeTruthy();
        expect(
            row.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).toBeTruthy();
        expect(
            row.getByText('Kunjungan Senin, 10 November 2036 · drg. Rina'),
        ).toBeTruthy();
    });

    it('tanpa tanggal: "Tanpa tanggal kontrol"; tanpa saran: "—"', () => {
        renderTable(
            followUps([staffPatientFollowUp({ due_on: null, note: null })]),
        );

        const row = within(byTest('staff-follow-up-4'));

        expect(row.getByText('Tanpa tanggal kontrol')).toBeTruthy();
        expect(row.getByText('—')).toBeTruthy();
    });

    it('"Lihat kunjungan" ke tab Kontrol kunjungan asal, h-11 md:h-8, nama aksesibel memuat tanggal kunjungan', () => {
        renderTable(followUps([staffPatientFollowUp()]));

        const link = byTest('follow-up-visit-4');

        expect(link.getAttribute('href')).toBe(
            '/staff/visits/12?tab=follow-ups',
        );
        expect(link.getAttribute('aria-label')).toBe(
            'Lihat kunjungan Senin, 10 November 2036',
        );
        expect(link.className).toContain('h-11');
        expect(link.className).toContain('md:h-8');
    });

    it('tanpa urut kolom dan tanpa teks jumlah ("1 jadwal kontrol")', () => {
        renderTable(followUps([staffPatientFollowUp()]));

        expect(screen.queryAllByLabelText(/^Urutkan /)).toHaveLength(0);
        expect(screen.queryByText(/^\d+ jadwal kontrol$/)).toBeNull();
    });
});

// Harapan: D-290/D-291/D-294, design/05-ux-writing.md §5: baris bawah paginasi "Halaman jadwal kontrol pasien" (rentang di kiri), selalu tampil;
// kosong di dalam tabel (D-273).
describe('StaffPatientFollowUpTable paginasi dan kosong (D-290, D-294)', () => {
    it('rentang baris bawah "1–10 dari 24"; paginasi `staff-follow-up-pagination`; pindah halaman membawa tab dan q', () => {
        renderTable(
            followUps([staffPatientFollowUp()], {
                last_page: 3,
                from: 1,
                to: 10,
                total: 24,
            }),
        );

        expect(
            byTest('staff-follow-up-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 24');
        expect(
            screen
                .getByRole('navigation', {
                    name: 'Halaman jadwal kontrol pasien',
                })
                .closest('[data-test="staff-follow-up-pagination"]'),
        ).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/patients/9',
            { tab: 'follow-ups', q: 'rina', page: '2' },
            expect.anything(),
        );
    });

    it('kosong: kalimat di dalam tabel, judul kolom tetap, paginasi tetap tampil', () => {
        renderTable(followUps([]));

        const table = byTest('staff-follow-up-table');

        expect(
            within(table).getByText('Jadwal kontrol tidak ditemukan.'),
        ).toBeTruthy();
        expect(table.querySelectorAll('thead th')).toHaveLength(5);
        expect(byTest('staff-follow-up-pagination')).toBeTruthy();
    });
});
