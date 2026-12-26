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
import type { PatientVisitListItem } from '@/components/visits-history/patient-visit';
import { patientVisitListItem } from '@/test-support/visits-history/patient-visit-fixture';
import { PatientVisitTable } from '@/components/visits-history/patient-visit-table';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: '/visits?q=siti' }),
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
    data: PatientVisitListItem[],
    meta: Partial<Paginated<unknown>['meta']> = {},
): Paginated<PatientVisitListItem> {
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

function renderTable(paginator: Paginated<PatientVisitListItem>) {
    return render(
        <PatientVisitTable
            visits={paginator}
            emptyState={<p>Belum ada riwayat kunjungan.</p>}
        />,
    );
}

function byTest(id: string): HTMLElement {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
}

// Harapan: domains/06-clinical-records/ui.md §2.7 `patient/visits/index` (D-285, D-289, D-297, D-298): Data Table bergaris, wadah `patient-visits`, baris `tr`
// `patient-visit-{id}`, kolom Pasien (inisial + nama, selalu disebut), Tanggal (lengkap, zona cabang), Dokter, Cabang, "Lihat
// kunjungan" `h-11 md:h-8` → `patient/visits/show`; tanpa urut kolom.
describe('PatientVisitTable (D-285, D-289, D-297)', () => {
    it('tabel `patient-visits` dengan judul kolom Pasien, Tanggal, Dokter, Cabang, Aksi dan baris <tr> patient-visit-{id}', () => {
        renderTable(
            visits([
                patientVisitListItem(),
                patientVisitListItem({ id: 6, patient_name: 'Budi Santoso' }),
            ]),
        );

        const table = byTest('patient-visits');
        expect(table.tagName).toBe('TABLE');
        expect(
            [...table.querySelectorAll('thead th')].map(
                (cell) => cell.textContent,
            ),
        ).toEqual(['Pasien', 'Tanggal', 'Dokter', 'Cabang', 'Aksi']);
        expect(
            [...table.querySelectorAll('tbody tr')].map((row) => [
                row.tagName,
                row.getAttribute('data-test'),
            ]),
        ).toEqual([
            ['TR', 'patient-visit-5'],
            ['TR', 'patient-visit-6'],
        ]);
    });

    it('isi baris: inisial dan nama pasien, tanggal lengkap zona cabang, dokter, cabang', () => {
        renderTable(visits([patientVisitListItem()]));

        const row = within(byTest('patient-visit-5'));

        expect(row.getByText('SA')).toBeTruthy();
        expect(row.getByText('Siti Aminah')).toBeTruthy();
        expect(row.getByText('Senin, 10 November 2036')).toBeTruthy();
        expect(row.getByText('drg. Rina')).toBeTruthy();
        expect(row.getByText('Cabang Utama')).toBeTruthy();
    });

    // domains/06-clinical-records/ui.md §2.7 `patient/visits/index` + D-73/D-192: tanggal mengikuti zona cabang. 17.30 UTC = 01.30 WITA tanggal berikutnya.
    it('tanggal lintas hari mengikuti zona cabang: 2036-11-09 17.30 UTC di Asia/Makassar = Senin, 10 November 2036', () => {
        renderTable(
            visits([
                patientVisitListItem({
                    id: 6,
                    patient_name: 'Dodi Pemilik',
                    doctor_name: 'drg. Budi',
                    branch_name: 'Cabang Timur',
                    branch_timezone: 'Asia/Makassar',
                    started_at: '2036-11-09T17:30:00.000Z',
                }),
            ]),
        );

        const row = within(byTest('patient-visit-6'));

        expect(row.getByText('Senin, 10 November 2036')).toBeTruthy();
        expect(row.getByText('drg. Budi')).toBeTruthy();
        expect(row.getByText('Cabang Timur')).toBeTruthy();
    });

    it('"Lihat kunjungan" ke /visits/{id} (portal pasien, domains/06-clinical-records/ui.md §2.7), bernama aksesibel lengkap, tinggi h-11 md:h-8 (D-297)', () => {
        renderTable(visits([patientVisitListItem()]));

        const link = within(byTest('patient-visit-5')).getByRole('link', {
            name: 'Lihat kunjungan Siti Aminah Senin, 10 November 2036',
        });

        expect(link.getAttribute('href')).toBe('/visits/5');
        expect(link.className).toContain('h-11');
        expect(link.className).toContain('md:h-8');
    });

    it('tanpa urut kolom dan tanpa "Urutkan menurut"', () => {
        renderTable(visits([patientVisitListItem()]));

        expect(screen.queryAllByLabelText(/^Urutkan /)).toHaveLength(0);
        expect(screen.queryByText('Urutkan menurut')).toBeNull();
    });
});

// Harapan: D-290/D-291/D-294 dan domains/06-clinical-records/ui.md §2.7: rentang baris bawah "1–10 dari N" di atas dan paginasi "Halaman riwayat kunjungan"
// di bawah, selalu tampil; keadaan kosong di dalam tabel (D-273); tanpa teks jumlah (D-288).
describe('PatientVisitTable paginasi dan kosong (D-288, D-290, D-294)', () => {
    it('baris bawah paginasi `patient-visits-pagination` di bawah tabel; pindah halaman membawa q', () => {
        renderTable(
            visits([patientVisitListItem()], {
                current_page: 1,
                last_page: 3,
                from: 1,
                to: 10,
                total: 24,
            }),
        );

        expect(
            byTest('patient-visits-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 24');

        const nav = screen.getByRole('navigation', {
            name: 'Halaman riwayat kunjungan',
        });
        expect(
            nav.closest('[data-test="patient-visits-pagination"]'),
        ).not.toBeNull();
        expect(
            byTest('patient-visits').compareDocumentPosition(
                byTest('patient-visits-pagination'),
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/visits',
            { q: 'siti', page: '2' },
            expect.anything(),
        );
    });

    it('kosong: tabel tetap tampil dengan kalimat kosong di dalamnya; baris bawah paginasi ("0 dari 0") tetap tampil', () => {
        renderTable(visits([]));

        const table = byTest('patient-visits');
        expect(
            within(table).getByText('Belum ada riwayat kunjungan.'),
        ).toBeTruthy();
        expect(table.querySelectorAll('thead th')).toHaveLength(5);
        expect(
            byTest('patient-visits-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('0 dari 0');
        expect(byTest('patient-visits-pagination')).toBeTruthy();
    });

    it('tanpa teks jumlah berkata benda ("1 kunjungan")', () => {
        renderTable(visits([patientVisitListItem()]));

        expect(screen.queryByText(/^\d+ kunjungan$/)).toBeNull();
    });
});
