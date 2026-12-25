import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import Reports from '@/pages/staff/reports/index';

const page = vi.hoisted(() => ({
    permissions: ['reports.view', 'reports.export'] as string[],
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/staff/reports?date_from=2036-11-10&date_to=2036-11-16',
        props: {
            auth: { user: { permissions: page.permissions } },
            errors: {},
            clinicTimezone: 'Asia/Jakarta',
        },
    }),
}));

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
    page.permissions = ['reports.view', 'reports.export'];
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
    vi.unstubAllGlobals();
});

type Props = Parameters<typeof Reports>[0];

const FILTERS: Props['filters'] = {
    period: 'week',
    date_from: '2036-11-10',
    date_to: '2036-11-16',
    branch_id: null,
    doctor_id: null,
    status: null,
    source: null,
};

const OPTIONS: Props['options'] = {
    branches: [{ id: 1, name: 'Cabang Cempaka' }],
    doctors: [{ id: 2, display_name: 'drg. Rina Wijaya' }],
    statuses: [{ value: 'completed', label: 'Selesai' }],
    sources: [{ value: 'online', label: 'Online' }],
};

const FILLED: Props['report'] = {
    timezone: 'Asia/Jakarta',
    counts: {
        registered: 6,
        completed: 4,
        cancelled: 1,
        ever_late: 1,
        no_show: 1,
        new_patients: 3,
        returning_patients: 1234,
    },
    practice_time: { average_exam_minutes: 24, after_hours_exams: 1 },
    session_delays: { marked_sessions: 3, average_minutes: 28 },
    status_counts: {},
    visits_by_doctor: [
        { doctor_id: 2, doctor_name: 'drg. Rina Wijaya', visit_count: 4 },
    ],
    visits_by_branch: [
        { branch_id: 1, branch_name: 'Cabang Cempaka', visit_count: 3 },
        { branch_id: 2, branch_name: 'Cabang Melati', visit_count: 1 },
    ],
    top_treatments: [
        { treatment: 'Tambal gigi', visit_count: 3 },
        { treatment: 'Scaling', visit_count: 1 },
    ],
    free_text_treatment_visits: 0,
    can_view_treatments: true,
};

const EMPTY: Props['report'] = {
    ...FILLED,
    counts: {
        registered: 0,
        completed: 0,
        cancelled: 0,
        ever_late: 0,
        no_show: 0,
        new_patients: 0,
        returning_patients: 0,
    },
    practice_time: { average_exam_minutes: null, after_hours_exams: 0 },
    session_delays: { marked_sessions: 0, average_minutes: null },
    visits_by_doctor: [],
    visits_by_branch: [],
    top_treatments: [],
    free_text_treatment_visits: 0,
};

function renderPage(report: Props['report'] = FILLED) {
    return render(
        <Reports filters={FILTERS} report={report} options={OPTIONS} />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

function rows(table: string): string[][] {
    return [
        ...document.querySelectorAll(`[data-test="${table}"] tbody tr`),
    ].map((row) =>
        [...(row as HTMLTableRowElement).cells].map(
            (cell) => cell.textContent?.trim() ?? '',
        ),
    );
}

// Harapan dipindah dari Browser (D-402): REPORT-01..05, REPORT-07, REPORT-08, REPORT-10; domains/10-reports-audit/ui.md §2.1, D-210 (susunan dan teks:
// h1, label bar atas, dua kelompok kartu, tiga tabel), D-208 (tanpa bagian tindakan bila `can_view_treatments` false),
// D-212 (menu "Ekspor" hanya bila izin `reports.export`), design/04-components/05-overlays-feedback.md §8 (kosong). Angka dari server = hasil Action:
// Feature `ReportPageTest`; tampilan angka dari Action asli tetap di Browser (`StaffReportsIndexTest`).
describe('staff/reports/index (domains/10-reports-audit/ui.md §2.1, D-210)', () => {
    it('judul halaman, satu h1 "Laporan", label Periode, rentang berlaku, dan tanpa pilihan Periode aktif untuk rentang manual', () => {
        renderPage();

        expect(text('title')).toBe('Laporan');
        expect(document.querySelectorAll('h1')).toHaveLength(1);
        expect(text('h1')).toBe('Laporan');
        expect(text('#report-period-label')).toBe('Periode');
        expect(
            screen.getByRole('button', { name: /^Tanggal:/ }).textContent,
        ).toBe('Tanggal: 10 Nov – 16 Nov 2036');
        expect(
            document.querySelectorAll(
                '[data-test="report-period"] [data-state="on"]',
            ),
        ).toHaveLength(0);
        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="report-period"] button',
                ),
            ].map((button) => button.textContent),
        ).toEqual(['Hari', 'Minggu', 'Bulan']);
    });

    it('dua kelompok kartu berjudul Pendaftaran dan Pasien; tujuh kartu urut domains/10-reports-audit/ui.md §2.1 dengan angka = props (pemisah ribuan id-ID)', () => {
        renderPage();

        expect(text('#report-group-registrations-title')).toBe('Pendaftaran');
        expect(text('#report-group-patients-title')).toBe('Pasien');

        const cards = [
            ...document.querySelectorAll(
                '[data-test^="report-count-"]:not([data-test$="-value"])',
            ),
        ].map((card) => [
            (card as HTMLElement).dataset.test?.replace('report-count-', ''),
            card.querySelector('p')?.textContent,
            card.querySelector('[data-test$="-value"]')?.textContent,
        ]);

        expect(cards).toEqual([
            ['registered', 'Terdaftar', '6'],
            ['completed', 'Selesai', '4'],
            ['cancelled', 'Dibatalkan', '1'],
            ['ever_late', 'Terlambat', '1'],
            ['no_show', 'Tidak Hadir', '1'],
            ['new_patients', 'Pasien baru', '3'],
            ['returning_patients', 'Kunjungan ulang', '1.234'],
        ]);
    });

    it('D-764, D-770: kelompok ketiga "Waktu praktik" di baris sendiri di bawah dua kelompok lain, empat kartu urut dengan label baku, "24 menit", "1", "3" dan "28 menit"', () => {
        renderPage();

        expect(text('#report-group-practice-time-title')).toBe('Waktu praktik');

        const group = document.querySelector(
            '[data-test="report-group-practice-time"]',
        ) as HTMLElement;
        const registrations = document.querySelector(
            '[data-test="report-group-registrations"]',
        ) as HTMLElement;
        const patients = document.querySelector(
            '[data-test="report-group-patients"]',
        ) as HTMLElement;

        expect(group.getAttribute('aria-labelledby')).toBe(
            'report-group-practice-time-title',
        );
        expect(group.parentElement).not.toBe(registrations.parentElement);
        expect(
            registrations.compareDocumentPosition(group) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            patients.compareDocumentPosition(group) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            group
                .querySelector('div.grid')
                ?.classList.contains('md:grid-cols-4'),
        ).toBe(true);
        expect(group.querySelector('[data-test^="report-count-"]')).toBeNull();

        const cards = [
            ...group.querySelectorAll(
                '[data-test^="report-time-"]:not([data-test$="-value"])',
            ),
        ].map((card) => [
            (card as HTMLElement).dataset.test?.replace('report-time-', ''),
            card.querySelector('p')?.textContent,
            card.querySelector('[data-test$="-value"]')?.textContent,
        ]);

        expect(cards).toEqual([
            ['average_exam_minutes', 'Rata-rata lama pemeriksaan', '24 menit'],
            ['after_hours_exams', 'Diperiksa setelah jam praktik', '1'],
            ['marked_sessions', 'Sesi jadwal mundur', '3'],
            ['average_delay_minutes', 'Rata-rata jadwal mundur', '28 menit'],
        ]);
    });

    it('D-764, D-770: rata-rata null tampil "—" dan hitungan nol tampil "0" (juga sesi jadwal mundur); angka ≥ 1000 memakai pemisah ribuan id-ID', () => {
        renderPage(EMPTY);

        expect(
            text('[data-test="report-time-average_exam_minutes-value"]'),
        ).toBe('—');
        expect(text('[data-test="report-time-after_hours_exams-value"]')).toBe(
            '0',
        );
        expect(text('[data-test="report-time-marked_sessions-value"]')).toBe(
            '0',
        );
        expect(
            text('[data-test="report-time-average_delay_minutes-value"]'),
        ).toBe('—');

        cleanup();
        renderPage({
            ...FILLED,
            practice_time: {
                average_exam_minutes: 1234,
                after_hours_exams: 1234,
            },
            session_delays: { marked_sessions: 1234, average_minutes: 1234 },
        });

        expect(
            text('[data-test="report-time-average_exam_minutes-value"]'),
        ).toBe('1.234 menit');
        expect(text('[data-test="report-time-after_hours_exams-value"]')).toBe(
            '1.234',
        );
        expect(text('[data-test="report-time-marked_sessions-value"]')).toBe(
            '1.234',
        );
        expect(
            text('[data-test="report-time-average_delay_minutes-value"]'),
        ).toBe('1.234 menit');
    });

    it('tabel dokter, cabang, dan tindakan: judul, catatan, kepala kolom, dan isi baris = props', () => {
        renderPage();

        expect(text('[data-test="report-doctors"]')).toContain(
            'Kunjungan per dokter',
        );
        expect(text('[data-test="report-doctors"]')).toContain(
            'Dihitung dari kunjungan yang selesai.',
        );
        expect(text('[data-test="report-branches"]')).toContain(
            'Kunjungan per cabang',
        );
        expect(text('[data-test="report-treatments"]')).toContain(
            'Tindakan terbanyak',
        );
        const heads = (table: string) =>
            [
                ...document.querySelectorAll(`[data-test="${table}"] thead th`),
            ].map((cell) => cell.textContent?.trim());

        expect(heads('report-doctors')).toEqual(['Dokter', 'Kunjungan']);
        expect(heads('report-branches')).toEqual(['Cabang', 'Kunjungan']);
        expect(heads('report-treatments')).toEqual(['Tindakan', 'Kunjungan']);
        expect(rows('report-doctors')).toEqual([['drg. Rina Wijaya', '4']]);
        expect(rows('report-branches')).toEqual([
            ['Cabang Cempaka', '3'],
            ['Cabang Melati', '1'],
        ]);
        expect(rows('report-treatments')).toEqual([
            ['Tambal gigi', '3'],
            ['Scaling', '1'],
        ]);
    });

    it('REPORT-07, design/04-components/05-overlays-feedback.md §8: tanpa data kartu bernilai 0, tabel dokter/cabang berkalimat kosong, tindakan "Tidak ada data"', () => {
        renderPage(EMPTY);

        expect(
            [
                ...document.querySelectorAll(
                    '[data-test$="-value"][data-test^="report-count-"]',
                ),
            ].map((value) => value.textContent),
        ).toEqual(Array(7).fill('0'));
        expect(text('[data-test="report-doctors-empty"]')).toBe(
            'Belum ada kunjungan selesai pada rentang ini.',
        );
        expect(text('[data-test="report-branches-empty"]')).toBe(
            'Belum ada kunjungan selesai pada rentang ini.',
        );
        expect(text('[data-test="report-treatments-empty"]')).toBe(
            'Tidak ada data',
        );
        expect(text('[data-test="report-treatments"]')).toContain(
            'Tindakan terbanyak',
        );
        expect(
            document.querySelectorAll('[data-test="report-doctors"] tbody tr'),
        ).toHaveLength(1);
    });

    it('REPORT-07, D-1031: kunjungan bertulisan bebas jadi baris paling akhir dengan teks baku, sesudah semua tindakan', () => {
        renderPage({ ...FILLED, free_text_treatment_visits: 2 });

        expect(rows('report-treatments')).toEqual([
            ['Tambal gigi', '3'],
            ['Scaling', '1'],
            ['Ditulis bebas (dari teks bebas, belum sah)', '2'],
        ]);
    });

    it('REPORT-07, D-1031: tanpa kunjungan bertulisan bebas baris itu tidak ada', () => {
        renderPage();

        expect(screen.queryByText(/Ditulis bebas/)).toBeNull();
    });

    it('REPORT-07, D-1031: hanya tulisan bebas menampilkan satu baris itu saja tanpa "Tidak ada data"', () => {
        renderPage({ ...EMPTY, free_text_treatment_visits: 1 });

        expect(rows('report-treatments')).toEqual([
            ['Ditulis bebas (dari teks bebas, belum sah)', '1'],
        ]);
        expect(screen.queryByText('Tidak ada data')).toBeNull();
    });

    it('REPORT-08, D-208: tanpa can_view_treatments (Admin) bagian tindakan tidak dirender sama sekali', () => {
        renderPage({ ...FILLED, can_view_treatments: false });

        expect(
            document.querySelector('[data-test="report-treatments"]'),
        ).toBeNull();
        expect(screen.queryByText('Tindakan terbanyak')).toBeNull();
        expect(screen.queryByText('Tidak ada data')).toBeNull();
        expect(rows('report-branches')).toHaveLength(2);
    });

    it('D-212: pemegang reports.export melihat tepat satu tombol utama "Ekspor" dengan tiga tautan unduh berteks baku', () => {
        renderPage();
        const trigger = screen.getByRole('button', { name: 'Ekspor' });

        expect(
            document.querySelectorAll('button[data-variant="default"]'),
        ).toHaveLength(1);
        expect(
            (
                document.querySelector(
                    'button[data-variant="default"]',
                ) as HTMLElement
            ).dataset.test,
        ).toBe('report-export');

        fireEvent.keyDown(trigger, { key: 'Enter' });

        expect(
            screen
                .getAllByRole('menuitem')
                .map((item) => item.textContent?.trim()),
        ).toEqual(['Ekspor PDF', 'Ekspor Excel (XLSX)', 'Ekspor CSV']);
    });

    it('REPORT-10, D-211, D-212: tanpa izin reports.export halaman tetap terbuka tetapi menu Ekspor tidak ada dan tidak ada tombol utama', () => {
        page.permissions = ['reports.view'];
        renderPage();

        expect(text('h1')).toBe('Laporan');
        expect(text('#report-period-label')).toBe('Periode');
        expect(
            document.querySelector('[data-test="report-export"]'),
        ).toBeNull();
        expect(document.body.textContent).not.toContain('Ekspor');
        expect(
            document.querySelectorAll('button[data-variant="default"]'),
        ).toHaveLength(0);
    });
});
