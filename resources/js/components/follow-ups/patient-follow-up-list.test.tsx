import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { patientFollowUp } from '@/components/follow-ups/follow-up-fixture';
import { PatientFollowUpList } from '@/components/follow-ups/patient-follow-up-list';

// Harapan: design/06 §3 `patient/follow-ups/index` (daftar baris: tanggal kontrol, pasien, rekomendasi singkat, badge
// `FollowUpStatus`; kosong "Belum ada jadwal kontrol."), design/04 §7.2 (daftar baris: avatar inisial, judul + deskripsi abu,
// kanan badge), design/07 §3 (tanggal lengkap) + §6 (nama pasien selalu disebut), kontrak D-189 (urutan dari server,
// `due_on` tanggal lokal cabang tanpa konversi, `note` = Saran kontrol), teks D-190 (d).
afterEach(() => cleanup());

function row(id: number): HTMLElement {
    return document.querySelector<HTMLElement>(
        `[data-test="patient-follow-up-${id}"]`,
    )!;
}

describe('PatientFollowUpList (design/06 §3, D-189, D-190)', () => {
    it('baris: nama pasien, "Kontrol {tanggal lengkap}", "dokter · cabang", saran kontrol utuh, badge status — urutan server', () => {
        render(
            <PatientFollowUpList
                followUps={[
                    patientFollowUp(),
                    patientFollowUp({
                        id: 9,
                        patient_name: 'Dodi Pemilik',
                        due_on: null,
                        note: null,
                        status: 'cancelled',
                        status_label: 'Dibatalkan',
                    }),
                ]}
            />,
        );

        const first = within(row(3));
        expect(first.getByText('Siti Aminah')).not.toBeNull();
        expect(
            first.getByText('Kontrol Selasa, 18 November 2036'),
        ).not.toBeNull();
        expect(first.getByText('drg. Rina · Cabang Utama')).not.toBeNull();
        expect(
            first.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).not.toBeNull();
        expect(first.getByText('Terjadwal').className).toContain(
            'bg-info-soft',
        );
        expect(first.getByText('SA')).not.toBeNull();

        const second = within(row(9));
        expect(second.getByText('Dodi Pemilik')).not.toBeNull();
        expect(
            second.getByText('Tanggal kontrol belum ditentukan'),
        ).not.toBeNull();
        expect(second.getByText('Dibatalkan').className).toContain('bg-muted');

        expect(
            [...document.querySelectorAll('li')].map(
                (item) => item.dataset.test,
            ),
        ).toEqual(['patient-follow-up-3', 'patient-follow-up-9']);
        // Tidak ada route detail kontrol (D-189): baris bukan tautan.
        expect(document.querySelectorAll('a')).toHaveLength(0);
    });

    it('kosong: bingkai tetap + "Belum ada jadwal kontrol." tanpa daftar (design/04 §10)', () => {
        render(<PatientFollowUpList followUps={[]} />);

        expect(screen.getByText('Belum ada jadwal kontrol.')).not.toBeNull();
        expect(document.querySelector('ul')).toBeNull();
        expect(
            document.querySelector('[data-test="patient-follow-ups"]'),
        ).not.toBeNull();
    });
});
