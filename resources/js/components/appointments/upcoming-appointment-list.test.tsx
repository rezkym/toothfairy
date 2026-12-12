import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { PatientDashboardAppointment } from '@/components/appointments/upcoming-appointment-list';
import { UpcomingAppointmentList } from '@/components/appointments/upcoming-appointment-list';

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

// Harapan dari domains/04-booking/ui.md §2.2 patient/dashboard, design/04-components/02-cards-alerts-badges.md §7 (badge: teks label server + tone), design/04-components/03-tables-lists.md §Daftar baris dan ringkasan (tanpa
// "Lihat semua" [D-36]), §8 (kosong), design/05-ux-writing.md §15.1 (tanggal/jam zona cabang) dan jawaban orchestrator D-137 butir 1b.
afterEach(() => cleanup());

/** Baris berdasarkan `data-test` (proyek memakai atribut `data-test`, bukan `data-testid`). */
function row(id: number): HTMLElement {
    const element = document.querySelector<HTMLElement>(
        `[data-test="upcoming-appointment-${id}"]`,
    );

    if (element === null) {
        throw new Error(`Baris ${id} tidak ada`);
    }

    return element;
}

function appointment(
    overrides: Partial<PatientDashboardAppointment> = {},
): PatientDashboardAppointment {
    return {
        id: 1,
        reference_number: 'BK-2026-00001',
        patient_name: 'Budi Pemilik',
        doctor_name: 'drg. Rina Wijaya',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-10T01:00:00.000000Z',
        ends_at: '2026-11-10T05:00:00.000000Z',
        status: 'registered',
        status_label: 'Terdaftar',
        ...overrides,
    };
}

describe('UpcomingAppointmentList (domains/04-booking/ui.md §2.2 patient/dashboard, D-137)', () => {
    it('seksi bertajuk h2 "Pendaftaran mendatang"', () => {
        render(<UpcomingAppointmentList appointments={[appointment()]} />);

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pendaftaran mendatang',
            }).textContent,
        ).toBe('Pendaftaran mendatang');
    });

    it('tiap baris menyebut nama pasien, "dokter · cabang", dan tanggal + rentang jam + zona cabang', () => {
        render(<UpcomingAppointmentList appointments={[appointment()]} />);

        expect(within(row(1)).getByText('Budi Pemilik').className).toContain(
            'font-semibold',
        );
        expect(
            within(row(1)).getByText('drg. Rina Wijaya · Cabang Utama'),
        ).toBeTruthy();
        expect(row(1).textContent).toContain(
            'Selasa, 10 November 2026 · 08.00–12.00 WIB',
        );
    });

    it('jam memakai zona cabang, bukan zona browser (WITA)', () => {
        render(
            <UpcomingAppointmentList
                appointments={[
                    appointment({
                        id: 2,
                        branch_timezone: 'Asia/Makassar',
                    }),
                ]}
            />,
        );

        expect(row(2).textContent).toContain('09.00–13.00 WITA');
    });

    it('badge memakai teks status_label dari server dengan tone design/04-components/02-cards-alerts-badges.md §8.1', () => {
        render(
            <UpcomingAppointmentList
                appointments={[
                    appointment({
                        id: 1,
                        status: 'pending_approval',
                        status_label: 'Menunggu Persetujuan',
                    }),
                    appointment({
                        id: 2,
                        status: 'registered',
                        status_label: 'Terdaftar',
                    }),
                    appointment({
                        id: 3,
                        status: 'in_service',
                        status_label: 'Sedang Diperiksa',
                    }),
                ]}
            />,
        );

        const badge = (id: number, label: string) =>
            within(row(id)).getByText(label);

        expect(badge(1, 'Menunggu Persetujuan').getAttribute('data-tone')).toBe(
            'warning',
        );
        expect(badge(2, 'Terdaftar').getAttribute('data-tone')).toBe('info');
        expect(badge(3, 'Sedang Diperiksa').getAttribute('data-tone')).toBe(
            'brand-solid',
        );
        expect(badge(1, 'Menunggu Persetujuan').dataset.slot).toBe('badge');
    });

    it('semua baris tampil tanpa batas dan urutan dari server dipertahankan [D-36]', () => {
        const rows = Array.from({ length: 8 }, (_, index) =>
            appointment({ id: index + 1, patient_name: `Pasien ${index + 1}` }),
        );

        render(<UpcomingAppointmentList appointments={rows} />);

        const items = screen.getAllByRole('listitem');

        expect(items).toHaveLength(8);
        expect(items.map((item) => item.dataset.test)).toEqual(
            rows.map((row) => `upcoming-appointment-${row.id}`),
        );
    });

    it('tanpa tautan "Lihat semua", tanpa tombol di baris, tanpa nomor BK; tiap baris satu tautan ke detail pendaftaran (D-139 butir 6, kontrak tertunda D-137 dipenuhi)', () => {
        const rows = [appointment({ id: 1 }), appointment({ id: 2 })];

        render(<UpcomingAppointmentList appointments={rows} />);

        expect(screen.queryByText(/lihat semua/i)).toBeNull();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
        expect(screen.queryByText(/BK-2026-00001/)).toBeNull();
        expect(
            screen
                .getAllByRole('link')
                .map((link) => link.getAttribute('href')),
        ).toEqual(['/appointments/1', '/appointments/2']);
        expect(within(row(1)).getAllByRole('link')).toHaveLength(1);
        expect(within(row(1)).getByRole('link').dataset.test).toBe(
            'upcoming-appointment-link-1',
        );
        expect(within(row(1)).getByRole('link').textContent).toContain(
            'Budi Pemilik',
        );
    });

    it('kosong: bingkai dan judul tetap, kalimat persis domains/04-booking/ui.md §4.4, tanpa daftar', () => {
        render(<UpcomingAppointmentList appointments={[]} />);

        expect(
            screen.getByRole('heading', { name: 'Pendaftaran mendatang' }),
        ).toBeTruthy();
        expect(
            screen.getByText(
                'Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan nomor antrean.',
            ),
        ).toBeTruthy();
        expect(screen.queryByRole('list')).toBeNull();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });
});
