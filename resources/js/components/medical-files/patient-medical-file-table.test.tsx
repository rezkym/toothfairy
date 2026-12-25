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

import type { StaffPatientMedicalFile } from '@/components/medical-files/medical-file';
import { staffPatientMedicalFile } from '@/test-support/medical-files/medical-file-fixture';
import { PatientMedicalFileTable } from '@/components/medical-files/patient-medical-file-table';
import type { Paginated } from '@/components/paginated';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: '/staff/patients/9?tab=files&q=ront',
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

beforeEach(() => get.mockReset());
afterEach(() => cleanup());

function files(
    data: StaffPatientMedicalFile[],
    meta: Partial<Paginated<unknown>['meta']> = {},
): Paginated<StaffPatientMedicalFile> {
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

function renderTable(paginator: Paginated<StaffPatientMedicalFile>) {
    return render(
        <PatientMedicalFileTable
            patientId={9}
            files={paginator}
            emptyState={<p>Lampiran tidak ditemukan.</p>}
        />,
    );
}

function byTest(id: string): HTMLElement {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
}

// Harapan: domains/06-clinical-records/ui.md §2.8 `staff/patients/show` tab Lampiran (D-285, D-288, D-289, D-297): `<section>` `medical-file-list` berjudul
// h2 "Lampiran" tanpa teks jumlah; Data Table `medical-file-table`; baris `medical-file-{id}`; kolom Berkas (ikon, nama, jenis
// dan ukuran), Status ("Terlihat pasien"/"Tersembunyi", `medical-file-status-{id}`), Diunggah (tanggal dan pengunggah),
// Kunjungan (kunjungan dan dokternya), "Unduh" (`medical-file-download-{id}`) dan "Lihat kunjungan"
// (`medical-file-visit-{id}`) `h-11 md:h-8`; hanya-baca; tanpa urut kolom.
describe('PatientMedicalFileTable (D-285, D-288, D-289, D-297)', () => {
    it('section "Lampiran" (region), tabel dengan kolom Berkas, Status, Diunggah, Kunjungan, Aksi dan baris <tr> medical-file-{id}', () => {
        renderTable(
            files([
                staffPatientMedicalFile(),
                staffPatientMedicalFile({ id: 8 }),
            ]),
        );

        const section = screen.getByRole('region', { name: 'Lampiran' });
        expect(section.getAttribute('data-test')).toBe('medical-file-list');
        expect(section.querySelector('h2')?.textContent).toBe('Lampiran');

        const table = byTest('medical-file-table');
        expect(
            [...table.querySelectorAll('thead th')].map(
                (cell) => cell.textContent,
            ),
        ).toEqual(['Berkas', 'Status', 'Diunggah', 'Kunjungan', 'Aksi']);
        expect(
            [...table.querySelectorAll('tbody tr')].map((row) => [
                row.tagName,
                row.getAttribute('data-test'),
            ]),
        ).toEqual([
            ['TR', 'medical-file-7'],
            ['TR', 'medical-file-8'],
        ]);
    });

    it('isi baris: nama, "PDF · 1,2 MB", diunggah "12 Nov 2036, 10.15 WIB · drg. Rina", "Kunjungan Senin, 10 November 2036 · drg. Rina"', () => {
        renderTable(files([staffPatientMedicalFile()]));

        const row = within(byTest('medical-file-7'));

        expect(row.getByText('Rontgen panoramik')).toBeTruthy();
        expect(row.getByText('PDF · 1,2 MB')).toBeTruthy();
        expect(
            row.getByText('12 Nov 2036, 10.15 WIB · drg. Rina'),
        ).toBeTruthy();
        expect(
            row.getByText('Kunjungan Senin, 10 November 2036 · drg. Rina'),
        ).toBeTruthy();
    });

    it('pengunggah tidak terbaca (null): hanya tanggal unggah', () => {
        renderTable(
            files([staffPatientMedicalFile({ uploaded_by_name: null })]),
        );

        expect(
            within(byTest('medical-file-7')).getByText(
                '12 Nov 2036, 10.15 WIB',
            ),
        ).toBeTruthy();
    });

    it.each([
        [false, 'Tersembunyi'],
        [true, 'Terlihat pasien'],
    ])(
        'status visible_to_patient=%s → "%s" (medical-file-status-{id})',
        (visible, label) => {
            renderTable(
                files([
                    staffPatientMedicalFile({ visible_to_patient: visible }),
                ]),
            );

            expect(byTest('medical-file-status-7').textContent).toBe(label);
        },
    );

    it('"Unduh" ke download_url (atribut download) dan "Lihat kunjungan" ke kunjungan asal tab Lampiran; keduanya h-11 md:h-8', () => {
        renderTable(files([staffPatientMedicalFile()]));

        const download = byTest('medical-file-download-7');
        expect(download.getAttribute('href')).toBe('/files/7/download');
        expect(download.hasAttribute('download')).toBe(true);
        expect(download.getAttribute('aria-label')).toBe(
            'Unduh Rontgen panoramik',
        );

        const visit = byTest('medical-file-visit-7');
        expect(visit.getAttribute('href')).toBe('/staff/visits/5?tab=files');
        expect(visit.getAttribute('aria-label')).toBe(
            'Lihat kunjungan Senin, 10 November 2036',
        );

        for (const link of [download, visit]) {
            expect(link.className).toContain('h-11');
            expect(link.className).toContain('md:h-8');
        }
    });

    it('tanpa urut kolom dan tanpa teks jumlah ("1 lampiran")', () => {
        renderTable(files([staffPatientMedicalFile()]));

        expect(screen.queryAllByLabelText(/^Urutkan /)).toHaveLength(0);
        expect(screen.queryByText(/^\d+ lampiran$/)).toBeNull();
    });
});

// Harapan: D-290/D-291/D-294, design/05-ux-writing.md §5: baris bawah paginasi "Halaman lampiran pasien" (rentang di kiri), selalu tampil;
// kosong di dalam tabel (D-273).
describe('PatientMedicalFileTable paginasi dan kosong (D-290, D-294)', () => {
    it('rentang baris bawah "1–10 dari 24"; paginasi `medical-file-pagination`; pindah halaman ke /staff/patients/9 membawa tab dan q', () => {
        renderTable(
            files([staffPatientMedicalFile()], {
                last_page: 3,
                from: 1,
                to: 10,
                total: 24,
            }),
        );

        expect(
            byTest('medical-file-pagination').querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–10 dari 24');
        expect(
            screen
                .getByRole('navigation', { name: 'Halaman lampiran pasien' })
                .closest('[data-test="medical-file-pagination"]'),
        ).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/patients/9',
            { tab: 'files', q: 'ront', page: '2' },
            expect.anything(),
        );
    });

    it('kosong: kalimat di dalam tabel, judul kolom tetap, paginasi tetap tampil', () => {
        renderTable(files([]));

        const table = byTest('medical-file-table');

        expect(
            within(table).getByText('Lampiran tidak ditemukan.'),
        ).toBeTruthy();
        expect(table.querySelectorAll('thead th')).toHaveLength(5);
        expect(byTest('medical-file-pagination')).toBeTruthy();
    });
});
