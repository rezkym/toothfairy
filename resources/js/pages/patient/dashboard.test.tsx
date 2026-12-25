import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { PatientDashboardAppointment } from '@/components/appointments/upcoming-appointment-list';
import { patientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import Dashboard from '@/pages/patient/dashboard';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/dashboard',
        props: { auth: { user: { name: 'Budi Pemilik' } } },
    }),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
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

/**
 * Isi halaman `patient/dashboard` (Beranda) dibuktikan di sini, bukan di Browser [D-402]. Harapan dari domains/04-booking/ui.md §2.2
 * (judul, h1, sapaan, "Pendaftaran mendatang" seluruh keluarga, tombol utama, butir 4 kartu "Kontrol berikutnya"),
 * design/04-components/02-cards-alerts-badges.md §8.1 (badge), design/04-components/05-overlays-feedback.md §8 (kosong), design/05-ux-writing.md §15.1 (format tanggal "Hari, d Bulan yyyy · jam–jam zona") dan teks D-137, D-190.
 * Tanggal dipilih tetap (2036): Selasa 11 Nov, Kamis 13 Nov; jam WIB = UTC+7.
 */
function appointment(
    overrides: Partial<PatientDashboardAppointment>,
): PatientDashboardAppointment {
    return {
        id: 1,
        reference_number: 'BK-20361111-0001',
        patient_name: 'Budi Pemilik',
        doctor_name: 'drg. Rina Wijaya',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2036-11-13T09:00:00.000000Z',
        ends_at: '2036-11-13T13:00:00.000000Z',
        status: 'registered',
        status_label: 'Terdaftar',
        ...overrides,
    };
}

const SOONER = appointment({
    id: 11,
    patient_name: 'Dodi Pemilik',
    starts_at: '2036-11-11T01:00:00.000000Z',
    ends_at: '2036-11-11T05:00:00.000000Z',
    status: 'pending_approval',
    status_label: 'Menunggu Persetujuan',
});
const LATER = appointment({ id: 12 });

function row(id: number): HTMLElement {
    return document.querySelector<HTMLElement>(
        `[data-test="upcoming-appointment-${id}"]`,
    )!;
}

describe('patient/dashboard (domains/04-booking/ui.md §2.2, D-137)', () => {
    it('BOOK-06, BOOK-19, domains/04-booking/ui.md §2.2 [D-137]: judul, h1, sapaan, seksi, baris seluruh keluarga berurutan, tombol Daftar ke dokter', () => {
        render(
            <Dashboard
                upcomingAppointments={[SOONER, LATER]}
                nextFollowUp={null}
            />,
        );

        expect(document.querySelector('title')!.textContent).toBe('Beranda');
        expect(document.querySelector('main h1, h1')!.textContent).toBe(
            'Beranda',
        );
        expect(document.querySelectorAll('h1')).toHaveLength(1);

        const greeting = document.querySelector(
            '[data-test="patient-home-greeting"]',
        )!;
        expect(greeting.textContent).toBe('Halo, Budi Pemilik');
        // Sapaan bukan judul (satu h1 per halaman).
        expect(greeting.tagName).not.toBe('H1');

        expect(
            document.querySelector('[data-test="upcoming-appointments"] h2')!
                .textContent,
        ).toBe('Pendaftaran mendatang');

        expect(within(row(11)).getByText('Dodi Pemilik')).not.toBeNull();
        expect(
            within(row(11)).getByText('drg. Rina Wijaya · Cabang Utama'),
        ).not.toBeNull();
        expect(row(11).textContent).toContain(
            'Selasa, 11 November 2036 · 08.00–12.00 WIB',
        );
        expect(row(11).querySelector('[data-slot="badge"]')!.textContent).toBe(
            'Menunggu Persetujuan',
        );

        expect(within(row(12)).getByText('Budi Pemilik')).not.toBeNull();
        expect(row(12).textContent).toContain(
            'Kamis, 13 November 2036 · 16.00–20.00 WIB',
        );
        expect(row(12).querySelector('[data-slot="badge"]')!.textContent).toBe(
            'Terdaftar',
        );

        expect(screen.queryByText('Lihat semua')).toBeNull();

        // Urutan server dipertahankan; tiap baris satu tautan ke detail pendaftaran (D-139 butir 6).
        expect(
            [
                ...document.querySelectorAll<HTMLElement>(
                    '[data-test="upcoming-appointments"] li',
                ),
            ].map((li) => li.dataset.test),
        ).toEqual(['upcoming-appointment-11', 'upcoming-appointment-12']);
        expect(
            [
                ...document.querySelectorAll<HTMLAnchorElement>(
                    '[data-test="upcoming-appointments"] a',
                ),
            ].map((a) => a.getAttribute('href')),
        ).toEqual(['/appointments/11', '/appointments/12']);

        const register = screen.getByRole('link', { name: 'Daftar ke dokter' });
        expect(register.dataset.test).toBe('patient-home-register');
        expect(register.getAttribute('href')).toBe('/booking');
    });

    it('BOOK-06, domains/04-booking/ui.md §2.2, design/04-components/05-overlays-feedback.md §8 [D-137]: tanpa pendaftaran → kalimat kosong persis, bingkai tetap, tombol utama tetap', () => {
        render(<Dashboard upcomingAppointments={[]} nextFollowUp={null} />);

        expect(
            document.querySelector('[data-test="upcoming-appointments"] h2')!
                .textContent,
        ).toBe('Pendaftaran mendatang');
        expect(
            document.querySelector('[data-test="upcoming-appointments"]')!
                .textContent,
        ).toContain(
            'Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan nomor antrean.',
        );
        expect(
            document.querySelector('[data-test="patient-home-greeting"]')!
                .textContent,
        ).toBe('Halo, Budi Pemilik');
        expect(
            screen
                .getByRole('link', { name: 'Daftar ke dokter' })
                .getAttribute('href'),
        ).toBe('/booking');
        expect(
            document.querySelector('[data-test="upcoming-appointments"] ul'),
        ).toBeNull();
        expect(
            document.querySelectorAll(
                'main [data-slot="alert"], [data-slot="alert"]',
            ),
        ).toHaveLength(0);
    });

    it('MED-07, design/03-layout-navigation-sidebar.md §2.1, design/03-layout-navigation.md §3, domains/06-clinical-records/ui.md §2.7 [D-189, D-190 a/c]: kartu "Kontrol berikutnya" tanpa jadwal → kalimat kosong dan tautan "Lihat jadwal kontrol" ke /follow-ups', () => {
        render(<Dashboard upcomingAppointments={[]} nextFollowUp={null} />);

        const card = document.querySelector('[data-test="next-follow-up"]')!;
        expect(card.querySelector('h2')!.textContent).toBe(
            'Kontrol berikutnya',
        );
        expect(card.textContent).toContain(
            'Belum ada jadwal kontrol berikutnya.',
        );
        expect(
            document
                .querySelector('[data-test="next-follow-up-link"]')!
                .getAttribute('href'),
        ).toBe('/follow-ups');
        expect(
            document.querySelector('[data-test="next-follow-up-link"]')!
                .textContent,
        ).toBe('Lihat jadwal kontrol');
    });

    it('MED-07, domains/06-clinical-records/ui.md §2.7 [D-189, D-190 a/c]: kartu "Kontrol berikutnya" berisi anggota, tanggal, badge, tautan; tampil sesudah "Pendaftaran mendatang"', () => {
        render(
            <Dashboard
                upcomingAppointments={[LATER]}
                nextFollowUp={patientFollowUp({
                    patient_name: 'Dodi Pemilik',
                    due_on: '2036-11-18',
                })}
            />,
        );

        const card = document.querySelector<HTMLElement>(
            '[data-test="next-follow-up"]',
        )!;
        expect(within(card).getByText('Dodi Pemilik')).not.toBeNull();
        expect(
            within(card).getByText('Kontrol Selasa, 18 November 2036'),
        ).not.toBeNull();
        expect(card.querySelector('[data-slot="badge"]')!.textContent).toBe(
            'Terjadwal',
        );
        expect(
            screen.queryByText('Belum ada jadwal kontrol berikutnya.'),
        ).toBeNull();
        expect(
            document
                .querySelector('[data-test="next-follow-up-link"]')!
                .getAttribute('href'),
        ).toBe('/follow-ups');

        // domains/04-booking/ui.md §2.2: urutan butir 2 (Pendaftaran mendatang) → butir 3 (Kontrol berikutnya).
        const upcoming = document.querySelector(
            '[data-test="upcoming-appointments"]',
        )!;
        expect(
            upcoming.compareDocumentPosition(card) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });
});
