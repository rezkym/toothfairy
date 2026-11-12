import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { patientVisitListItem } from '@/components/visits-history/patient-visit-fixture';
import { PatientVisitList } from '@/components/visits-history/patient-visit-list';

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

// Harapan: design/06 §3 `patient/visits/index` (daftar baris: tanggal, pasien, dokter, cabang; kosong "Belum ada riwayat
// kunjungan."), design/04 §7.2 (avatar inisial, judul 16/600 + deskripsi abu), design/07 §3 (tanggal lengkap zona cabang)
// + §6 (nama pasien selalu disebut), D-191 (a) urutan server, D-192 (f) baris = tautan detail.
describe('PatientVisitList (design/06 §3, D-191, D-192)', () => {
    it('baris berurutan server: avatar, nama pasien, tanggal lengkap zona cabang, "dokter · cabang", tautan ke detail', () => {
        render(
            <PatientVisitList
                visits={[
                    patientVisitListItem(),
                    patientVisitListItem({
                        id: 6,
                        patient_name: 'Dodi Pemilik',
                        doctor_name: 'drg. Budi',
                        branch_name: 'Cabang Timur',
                        branch_timezone: 'Asia/Makassar',
                        started_at: '2036-11-09T17:30:00.000Z',
                    }),
                ]}
            />,
        );

        const first = document.querySelector<HTMLElement>(
            '[data-test="patient-visit-5"]',
        )!;
        const row = within(first);
        expect(row.getByText('Siti Aminah')).not.toBeNull();
        expect(row.getByText('SA')).not.toBeNull();
        expect(row.getByText('Senin, 10 November 2036')).not.toBeNull();
        expect(row.getByText('drg. Rina · Cabang Utama')).not.toBeNull();
        const link = row.getByRole('link', {
            name: 'Lihat kunjungan Siti Aminah Senin, 10 November 2036',
        });
        expect(link.getAttribute('href')).toBe('/visits/5');

        // 17.30 UTC = 01.30 WITA tanggal berikutnya: tanggal mengikuti zona cabang.
        const second = within(
            document.querySelector<HTMLElement>(
                '[data-test="patient-visit-6"]',
            )!,
        );
        expect(second.getByText('Senin, 10 November 2036')).not.toBeNull();
        expect(second.getByText('drg. Budi · Cabang Timur')).not.toBeNull();

        expect(
            [...document.querySelectorAll('li')].map(
                (item) => item.dataset.test,
            ),
        ).toEqual(['patient-visit-5', 'patient-visit-6']);
    });

    it('kosong: bingkai tetap + "Belum ada riwayat kunjungan." tanpa daftar', () => {
        render(<PatientVisitList visits={[]} />);

        expect(screen.getByText('Belum ada riwayat kunjungan.')).not.toBeNull();
        expect(document.querySelector('ul')).toBeNull();
        expect(
            document.querySelector('[data-test="patient-visits"]'),
        ).not.toBeNull();
    });
});
