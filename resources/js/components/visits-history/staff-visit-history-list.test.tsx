import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffVisitHistoryItem } from '@/test-support/visits-history/patient-visit-fixture';
import { StaffVisitHistoryList } from '@/components/visits-history/staff-visit-history-list';

// D-289 (2): daftar menjadi Data Table tanpa cari dan tanpa paginasi; `useDataTable` membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/staff/visits/9',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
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

// Harapan: domains/06-clinical-records/ui.md §2.1 `staff/visits/show` (riwayat dari dokter lain di daftar baris, ACCESS-12) dan `staff/patients/show`
// tab Kunjungan (daftar baris tanggal, dokter, cabang → `staff/visits/show`), design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, §Daftar baris dan ringkasan, design/04-components/05-overlays-feedback.md §8, kontrak
// `StaffVisitHistoryResource` (D-191 e, tanggal di zona `branch_timezone`), teks D-192 (e/f). D-289 (2)(3): Data Table
// bergaris tanpa cari dan tanpa paginasi (`<section>` berisi `<table>`, baris `<tr>` dengan `data-test` lama); "dokter ·
// cabang" kini dua kolom (Dokter, Cabang); D-288: tanpa total "{n} kunjungan".
describe('StaffVisitHistoryList (domains/06-clinical-records/ui.md §2.1, D-191 e, D-192)', () => {
    it('D-288, D-289: judul tanpa total, baris tanggal lengkap zona cabang, kolom dokter dan cabang, "Lihat kunjungan" ke staff/visits/{id}', () => {
        render(
            <StaffVisitHistoryList
                testId="visit-history"
                heading="Riwayat kunjungan dari dokter lain"
                emptyText="Belum ada kunjungan untuk Siti Aminah."
                visits={[
                    staffVisitHistoryItem(),
                    staffVisitHistoryItem({
                        id: 12,
                        started_at: '2036-10-01T02:00:00.000Z',
                        doctor_name: 'drg. Rina',
                        branch_name: 'Cabang Utama',
                        branch_timezone: 'Asia/Jakarta',
                    }),
                ]}
            />,
        );

        const section = screen.getByRole('region', {
            name: 'Riwayat kunjungan dari dokter lain',
        });
        expect(section.dataset.test).toBe('visit-history');
        expect(screen.queryByText('2 kunjungan')).toBeNull();
        expect(
            within(screen.getByRole('table'))
                .getAllByRole('columnheader')
                .map((head) => head.textContent),
        ).toEqual(['Tanggal', 'Dokter', 'Cabang', 'Aksi']);
        expect(screen.queryByRole('navigation')).toBeNull();
        const row = within(
            document.querySelector<HTMLElement>(
                '[data-test="visit-history-11"]',
            )!,
        );
        expect(row.getByText('Senin, 10 November 2036')).not.toBeNull();
        expect(row.getByText('drg. Budi')).not.toBeNull();
        expect(row.getByText('Cabang Timur')).not.toBeNull();
        expect(
            row
                .getByRole('link', {
                    name: 'Lihat kunjungan Senin, 10 November 2036',
                })
                .getAttribute('href'),
        ).toBe('/staff/visits/11');
        expect(
            [...document.querySelectorAll('tbody tr')].map(
                (item) => (item as HTMLElement).dataset.test,
            ),
        ).toEqual(['visit-history-11', 'visit-history-12']);
        expect(
            document.querySelector('[data-test="visit-history-table"]')
                ?.tagName,
        ).toBe('TABLE');
    });

    it('D-273, D-289: kosong: judul tetap, tabel tetap dengan teks kosong di sel, tanpa total dan paginasi', () => {
        render(
            <StaffVisitHistoryList
                testId="patient-visits"
                heading="Kunjungan"
                emptyText="Belum ada kunjungan untuk Siti Aminah."
                visits={[]}
            />,
        );

        expect(
            screen.getByText('Belum ada kunjungan untuk Siti Aminah.'),
        ).not.toBeNull();
        expect(
            screen
                .getByText('Belum ada kunjungan untuk Siti Aminah.')
                .closest('tbody td'),
        ).not.toBeNull();
        expect(screen.queryByText('0 kunjungan')).toBeNull();
        expect(screen.queryByRole('navigation')).toBeNull();
        expect(document.querySelector('ul')).toBeNull();
    });
});
