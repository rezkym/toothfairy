import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { staffVisitHistoryItem } from '@/components/visits-history/patient-visit-fixture';
import { StaffVisitHistoryList } from '@/components/visits-history/staff-visit-history-list';

vi.mock('@inertiajs/react', () => ({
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

afterEach(() => cleanup());

// Harapan: design/06 §4 `staff/visits/show` (riwayat dari dokter lain di daftar baris, ACCESS-12) dan `staff/patients/show`
// tab Kunjungan (daftar baris tanggal, dokter, cabang → `staff/visits/show`), design/04 §7.1/§7.2/§10, kontrak
// `StaffVisitHistoryResource` (D-191 e, tanggal di zona `branch_timezone`), teks D-192 (e/f).
describe('StaffVisitHistoryList (design/06 §4, D-191 e, D-192)', () => {
    it('judul + total, baris tanggal lengkap zona cabang, "dokter · cabang", "Lihat kunjungan" ke staff/visits/{id}', () => {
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
        expect(screen.getByText('2 kunjungan')).not.toBeNull();
        const row = within(
            document.querySelector<HTMLElement>(
                '[data-test="visit-history-11"]',
            )!,
        );
        expect(row.getByText('Senin, 10 November 2036')).not.toBeNull();
        expect(row.getByText('drg. Budi · Cabang Timur')).not.toBeNull();
        expect(
            row
                .getByRole('link', {
                    name: 'Lihat kunjungan Senin, 10 November 2036',
                })
                .getAttribute('href'),
        ).toBe('/staff/visits/11');
        expect(
            [...document.querySelectorAll('li')].map(
                (item) => item.dataset.test,
            ),
        ).toEqual(['visit-history-11', 'visit-history-12']);
    });

    it('kosong: bingkai + judul tetap dengan teks kosong', () => {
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
        expect(screen.queryByText('0 kunjungan')).toBeNull();
        expect(document.querySelector('ul')).toBeNull();
    });
});
