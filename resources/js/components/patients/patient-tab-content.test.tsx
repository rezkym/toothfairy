import { cleanup, fireEvent, render, screen } from '@testing-library/react';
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

import { stubMatchMedia } from '@/hooks/stub-match-media';
import { staffPatientFollowUp } from '@/components/follow-ups/follow-up-fixture';
import { staffPatientMedicalFile } from '@/components/medical-files/medical-file-fixture';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';
import { PatientTabContent } from '@/components/patients/patient-tab-content';
import type { StaffPatient } from '@/components/patients/patient-options';
import { staffVisitHistoryItem } from '@/components/visits-history/patient-visit-fixture';

const { get, pageProps, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageProps: { current: { errors: {} } as Record<string, unknown> },
    pageState: { url: '/staff/patients/7?tab=visits' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url, props: pageProps.current }),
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

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
    get.mockReset();
    pageProps.current = { errors: {} };
    pageState.url = '/staff/patients/7?tab=visits';
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

afterEach(cleanup);

// D-255, jawaban orchestrator Q4/Q5/Q6: tab Kunjungan, Kontrol, Lampiran + kolom cari `q` + paginasi bersama; tab aktif di URL
// (`?tab=`) dibawa saat mencari; kata cari memilih kalimat kosong "tidak ditemukan". D-289: ketiga tab = Data Table bergaris
// (bukan daftar baris); D-288: tanpa teks jumlah "{n} kunjungan/jadwal kontrol/lampiran" (rentang di baris bawah, D-291);
// D-287: cari otomatis (Enter langsung), minimal 2 huruf; `PatientTabContent` tanpa prop `timeZone` (sel membaca
// `clinicTimezone` lewat `usePage()`).
const PATIENT: StaffPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
    nik: null,
    birth_date: null,
    gender: null,
    gender_label: null,
    address: null,
};

function renderTab(
    overrides: Partial<Parameters<typeof PatientTabContent>[0]>,
) {
    return render(
        <PatientTabContent
            tab="visits"
            patient={PATIENT}
            q={null}
            visits={singlePage([staffVisitHistoryItem()])}
            files={null}
            followUps={null}
            canManageFiles
            {...overrides}
        />,
    );
}

function manyPages<T>(rows: T[], total: number): Paginated<T> {
    return {
        data: rows,
        meta: {
            current_page: 1,
            per_page: 10,
            total,
            last_page: 3,
            from: 1,
            to: rows.length,
        },
        links: { prev: null, next: '/staff/patients/7?tab=visits&page=2' },
    };
}

describe('PatientTabContent (D-255)', () => {
    it('D-287, D-288, D-289: tab Kunjungan: kolom cari dokter/cabang, mencari (Enter) mengirim tab + q, tanpa total tetapi rentang di baris bawah, paginasi', () => {
        renderTab({ visits: manyPages([staffVisitHistoryItem()], 22) });

        const field = screen.getByLabelText('Cari kunjungan');
        expect(field.getAttribute('placeholder')).toBe('Dokter atau cabang');
        expect(screen.queryByText('22 kunjungan')).toBeNull();
        expect(
            document
                .querySelector('[data-test="patient-visit-history-pagination"]')
                ?.querySelector('[data-slot="pagination-range"]')?.textContent,
        ).toBe('1–1 dari 22');
        expect(
            screen.getByRole('navigation', {
                name: 'Halaman kunjungan pasien',
            }),
        ).not.toBeNull();

        fireEvent.change(field, { target: { value: 'Rina' } });
        fireEvent.submit(field.closest('form')!);

        expect(get).toHaveBeenCalledWith(
            '/staff/patients/7',
            { tab: 'visits', q: 'Rina' },
            expect.anything(),
        );
    });

    it('tab Kunjungan: kosong tanpa kata cari = "Belum ada kunjungan"; dengan kata cari = "tidak ditemukan"', () => {
        renderTab({ visits: singlePage([]) });
        expect(
            screen.getByText('Belum ada kunjungan untuk Siti Aminah.'),
        ).not.toBeNull();

        cleanup();
        renderTab({ visits: singlePage([]), q: 'Zul' });
        expect(
            screen.getByText(
                'Kunjungan tidak ditemukan. Periksa ejaan kata kunci.',
            ),
        ).not.toBeNull();
    });

    it.each([
        ['visits', 'kunjungan'],
        ['files', 'lampiran'],
        ['follow-ups', 'jadwal kontrol'],
    ] as const)(
        'D-392 (S3): tab %s kosong dengan nama berakhir titik: satu titik penutup, bukan dua',
        (tab, noun) => {
            const patient = { ...PATIENT, name: 'Budi Santoso, S.E.' };
            pageState.url = `/staff/patients/7?tab=${tab}`;
            renderTab({
                tab,
                patient,
                visits: tab === 'visits' ? singlePage([]) : null,
                files: tab === 'files' ? singlePage([]) : null,
                followUps: tab === 'follow-ups' ? singlePage([]) : null,
            });

            expect(
                screen.getByText(`Belum ada ${noun} untuk Budi Santoso, S.E.`),
            ).not.toBeNull();
            expect(
                screen.queryByText(
                    `Belum ada ${noun} untuk Budi Santoso, S.E..`,
                ),
            ).toBeNull();

            // D-273, D-289 (dulu Browser `StaffPatientShowTest`): kosong = satu baris kalimat di dalam tabel.
            const table = {
                visits: 'patient-visit-history-table',
                'follow-ups': 'staff-follow-up-table',
                files: null,
            }[tab];

            if (table !== null) {
                const rows = document.querySelectorAll(
                    `[data-test="${table}"] tbody tr`,
                );

                expect(rows).toHaveLength(1);
                expect(
                    rows[0].querySelector('[data-slot="table-empty"]'),
                ).not.toBeNull();
            }

            cleanup();
            renderTab({
                tab,
                patient: { ...PATIENT, name: 'Siti Aminah' },
                visits: tab === 'visits' ? singlePage([]) : null,
                files: tab === 'files' ? singlePage([]) : null,
                followUps: tab === 'follow-ups' ? singlePage([]) : null,
            });

            expect(
                screen.getByText(`Belum ada ${noun} untuk Siti Aminah.`),
            ).not.toBeNull();
        },
    );

    it('D-287 (2): kata cari satu huruf tidak dikirim (minimal 2 huruf)', () => {
        renderTab({ visits: singlePage([staffVisitHistoryItem()]) });

        const field = screen.getByLabelText('Cari kunjungan');
        fireEvent.change(field, { target: { value: 'R' } });
        fireEvent.submit(field.closest('form')!);

        expect(get).not.toHaveBeenCalled();
    });

    it('D-288, D-289: tab Kontrol: kolom cari nama dokter dan daftar jadwal kontrol (tabel, tanpa total)', () => {
        pageState.url = '/staff/patients/7?tab=follow-ups';
        renderTab({
            tab: 'follow-ups',
            visits: null,
            followUps: singlePage([staffPatientFollowUp()]),
        });

        expect(
            screen
                .getByLabelText('Cari jadwal kontrol')
                .getAttribute('placeholder'),
        ).toBe('Nama dokter');
        expect(screen.queryByText('1 jadwal kontrol')).toBeNull();
        expect(
            document.querySelector('[data-test="staff-follow-up-table"]')
                ?.tagName,
        ).toBe('TABLE');

        const field = screen.getByLabelText('Cari jadwal kontrol');
        fireEvent.change(field, { target: { value: 'Rina' } });
        fireEvent.submit(field.closest('form')!);
        expect(get).toHaveBeenCalledWith(
            '/staff/patients/7',
            { tab: 'follow-ups', q: 'Rina' },
            expect.anything(),
        );
    });

    it('D-288, D-289: tab Lampiran: kolom cari nama berkas atau dokter, tabel tanpa total; tanpa hak kelola hanya alert tanpa kolom cari', () => {
        pageState.url = '/staff/patients/7?tab=files';
        renderTab({
            tab: 'files',
            visits: null,
            files: singlePage([staffPatientMedicalFile()]),
        });

        expect(
            screen.getByLabelText('Cari lampiran').getAttribute('placeholder'),
        ).toBe('Nama berkas atau dokter');
        expect(screen.queryByText('1 lampiran')).toBeNull();
        expect(
            document.querySelector('[data-test="medical-file-table"]')?.tagName,
        ).toBe('TABLE');

        cleanup();
        renderTab({
            tab: 'files',
            visits: null,
            files: null,
            canManageFiles: false,
        });
        expect(screen.queryByLabelText('Cari lampiran')).toBeNull();
        expect(screen.getByRole('status')).not.toBeNull();
    });

    it('tab Ringkasan: tidak ada kolom cari daftar', () => {
        renderTab({ tab: 'summary', visits: null });

        expect(screen.queryByRole('search')).toBeNull();
    });
});

function follows(first: Element, second: Element): boolean {
    return Boolean(
        first.compareDocumentPosition(second) &
        Node.DOCUMENT_POSITION_FOLLOWING,
    );
}

function stubViewport(phone: boolean): void {
    vi.stubGlobal('matchMedia', () => ({
        matches: phone,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
}

const TAB_CASES = [
    ['visits', 'Kunjungan', 'patient-visit-history'],
    ['files', 'Lampiran', 'medical-file-list'],
    ['follow-ups', 'Jadwal kontrol', 'staff-follow-up-list'],
] as const;

function renderOnlyTab(tab: (typeof TAB_CASES)[number][0]) {
    pageState.url = `/staff/patients/7?tab=${tab}`;

    return renderTab({
        tab,
        visits: tab === 'visits' ? singlePage([staffVisitHistoryItem()]) : null,
        files: tab === 'files' ? singlePage([staffPatientMedicalFile()]) : null,
        followUps:
            tab === 'follow-ups' ? singlePage([staffPatientFollowUp()]) : null,
    });
}

// D-392 (S5, design/03-layout-navigation-tab.md §7a, design/03-layout-navigation-tab.md §7a): urutan DOM = urutan tampilan; judul tab paling atas di semua lebar, bar atas dan
// tabel di dalam `<section>` sesudah judul. Layar lebar tidak berubah (judul, lalu "Baris per halaman" kiri dan cari kanan).
describe.each(TAB_CASES)(
    'PatientTabContent urutan judul → cari → tabel, tab %s (D-392 S5)',
    (tab, title, sectionTestId) => {
        afterEach(() => vi.unstubAllGlobals());

        it('ponsel: judul paling atas, lalu kolom cari, lalu "Urutkan menurut"/"Baris per halaman", lalu tabel', () => {
            stubViewport(true);
            renderOnlyTab(tab);

            const section = document.querySelector(
                `[data-test="${sectionTestId}"]`,
            )!;
            const heading = screen.getByRole('heading', {
                level: 2,
                name: title,
            });
            const search = screen.getByRole('search');
            const perPage = screen.getByLabelText('Baris per halaman');
            const table = section.querySelector('table')!;

            expect(section.getAttribute('aria-labelledby')).toBe(heading.id);
            expect(section.firstElementChild).toBe(heading);
            expect(section.contains(search)).toBe(true);
            expect(follows(heading, search)).toBe(true);
            expect(follows(search, perPage)).toBe(true);
            expect(follows(perPage, table)).toBe(true);
        });

        it('≥768px (tidak berubah): judul, lalu "Baris per halaman", lalu kolom cari di baris atas yang sama, lalu tabel', () => {
            stubViewport(false);
            renderOnlyTab(tab);

            const section = document.querySelector(
                `[data-test="${sectionTestId}"]`,
            )!;
            const heading = screen.getByRole('heading', {
                level: 2,
                name: title,
            });
            const search = screen.getByRole('search');
            const perPage = screen.getByLabelText('Baris per halaman');
            const table = section.querySelector('table')!;

            expect(section.firstElementChild).toBe(heading);
            expect(follows(heading, perPage)).toBe(true);
            expect(follows(perPage, search)).toBe(true);
            expect(follows(search, table)).toBe(true);
            expect(
                search.closest('[data-slot="data-table-controls"]'),
            ).not.toBeNull();
        });
    },
);
