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

import { patientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpTable } from '@/components/follow-ups/patient-follow-up-table';
import type { Paginated } from '@/components/paginated';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: '/follow-ups?q=siti' }),
}));

beforeEach(() => {
    get.mockReset();
    // `ExpandableText` mengukur teks lewat ResizeObserver (06-testing-konvensi.md §Vitest).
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
    data: PatientFollowUp[],
    meta: Partial<Paginated<unknown>['meta']> = {},
): Paginated<PatientFollowUp> {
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

function renderTable(paginator: Paginated<PatientFollowUp>) {
    return render(
        <PatientFollowUpTable
            followUps={paginator}
            emptyState={<p>Belum ada jadwal kontrol.</p>}
        />,
    );
}

function byTest(id: string): HTMLElement {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
}

// Harapan: domains/06-clinical-records/ui.md §2.7 `patient/follow-ups/index` (D-285, D-289, D-299 j8): Data Table bergaris, wadah `patient-follow-ups`, baris
// `patient-follow-up-{id}`; kolom Pasien, Kontrol (tanggal kontrol), Dokter, Cabang, Saran kontrol (utuh), Status (badge
// `FollowUpStatus`); tanpa urut kolom. design/05-ux-writing.md §15.1: tanggal lengkap `EEEE, d MMMM yyyy`.
describe('PatientFollowUpTable (D-285, D-289, D-299 j8)', () => {
    it('tabel `patient-follow-ups`: judul kolom Pasien, Kontrol, Dokter, Cabang, Saran kontrol, Status; baris <tr> patient-follow-up-{id}', () => {
        renderTable(
            followUps([
                patientFollowUp(),
                patientFollowUp({ id: 4, patient_name: 'Budi Santoso' }),
            ]),
        );

        const table = byTest('patient-follow-ups');
        expect(table.tagName).toBe('TABLE');
        expect(
            [...table.querySelectorAll('thead th')].map(
                (cell) => cell.textContent,
            ),
        ).toEqual([
            'Pasien',
            'Kontrol',
            'Dokter',
            'Cabang',
            'Saran kontrol',
            'Status',
        ]);
        expect(
            [...table.querySelectorAll('tbody tr')].map((row) => [
                row.tagName,
                row.getAttribute('data-test'),
            ]),
        ).toEqual([
            ['TR', 'patient-follow-up-3'],
            ['TR', 'patient-follow-up-4'],
        ]);
    });

    it('isi baris: inisial dan nama pasien, "Kontrol {tanggal lengkap}", dokter, cabang, Saran kontrol utuh, badge status', () => {
        renderTable(followUps([patientFollowUp()]));

        const row = within(byTest('patient-follow-up-3'));

        expect(row.getByText('SA')).toBeTruthy();
        expect(row.getByText('Siti Aminah')).toBeTruthy();
        expect(row.getByText('Kontrol Selasa, 18 November 2036')).toBeTruthy();
        expect(row.getByText('drg. Rina')).toBeTruthy();
        expect(row.getByText('Cabang Utama')).toBeTruthy();
        expect(
            row.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).toBeTruthy();
        expect(row.getByText('Terjadwal')).toBeTruthy();
    });

    it('tanpa tanggal: "Tanggal kontrol belum ditentukan"; tanpa saran: kolom kosong', () => {
        renderTable(followUps([patientFollowUp({ due_on: null, note: null })]));

        const row = byTest('patient-follow-up-3');

        expect(
            within(row).getByText('Tanggal kontrol belum ditentukan'),
        ).toBeTruthy();
        expect(row.querySelector('td:nth-child(5)')?.textContent).toBe('');
    });

    it('tanpa urut kolom dan tanpa teks jumlah ("1 jadwal kontrol")', () => {
        renderTable(followUps([patientFollowUp()]));

        expect(screen.queryAllByLabelText(/^Urutkan /)).toHaveLength(0);
        expect(screen.queryByText(/^\d+ jadwal kontrol$/)).toBeNull();
    });
});

// Harapan: D-290/D-291/D-294 dan domains/06-clinical-records/ui.md §2.7: baris bawah paginasi "Halaman jadwal kontrol" di bawah, selalu
// tampil; keadaan kosong di dalam tabel (D-273).
describe('PatientFollowUpTable paginasi dan kosong (D-290, D-294)', () => {
    it('rentang baris bawah "1–10 dari 24" di atas; paginasi `patient-follow-ups-pagination` berlabel; pindah halaman membawa q', () => {
        renderTable(
            followUps([patientFollowUp()], {
                last_page: 3,
                from: 1,
                to: 10,
                total: 24,
            }),
        );

        expect(
            byTest('patient-follow-ups-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 24');
        expect(
            screen
                .getByRole('navigation', { name: 'Halaman jadwal kontrol' })
                .closest('[data-test="patient-follow-ups-pagination"]'),
        ).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman terakhir' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/follow-ups',
            { q: 'siti', page: '3' },
            expect.anything(),
        );
    });

    it('kosong: kalimat di dalam tabel, judul kolom tetap, baris bawah paginasi ("0 dari 0") tetap tampil', () => {
        renderTable(followUps([]));

        const table = byTest('patient-follow-ups');

        expect(
            within(table).getByText('Belum ada jadwal kontrol.'),
        ).toBeTruthy();
        expect(table.querySelectorAll('thead th')).toHaveLength(6);
        expect(
            byTest('patient-follow-ups-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('0 dari 0');
        expect(byTest('patient-follow-ups-pagination')).toBeTruthy();
    });
});
