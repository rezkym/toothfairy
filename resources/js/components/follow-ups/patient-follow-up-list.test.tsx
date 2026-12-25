import { cleanup, render, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { patientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { PatientFollowUpRow } from '@/components/follow-ups/patient-follow-up-list';

// Harapan: domains/06-clinical-records/ui.md §2.7 (baris kontrol: tanggal kontrol, pasien, rekomendasi singkat, badge `FollowUpStatus`), design/04-components/03-tables-lists.md §Daftar baris dan ringkasan
// (baris: avatar inisial, judul + deskripsi abu, kanan badge), design/05-ux-writing.md §15.1 (tanggal lengkap) + design/05-ux-writing.md §17 (nama pasien selalu
// disebut), kontrak D-189 (`due_on` tanggal lokal cabang tanpa konversi, `note` = Saran kontrol), teks D-190 (d).
// D-289 (1): `PatientFollowUpList` dihapus; `patient/follow-ups` memakai `PatientFollowUpTable` (Data Table), sedangkan
// `PatientFollowUpRow` tetap dipakai kartu kontrak berikutnya dan detail kunjungan pasien. Karena itu test ini kini menguji
// `PatientFollowUpRow` di dalam `<ul>`; kasus "kosong" milik daftar lama pindah ke `PatientFollowUpTable`.
afterEach(() => cleanup());

function row(id: number): HTMLElement {
    return document.querySelector<HTMLElement>(
        `[data-test="patient-follow-up-${id}"]`,
    )!;
}

describe('PatientFollowUpRow (domains/06-clinical-records/ui.md §2.7, D-189, D-190, D-289)', () => {
    it('baris: nama pasien, "Kontrol {tanggal lengkap}", "dokter · cabang", saran kontrol utuh, badge status — urutan sesuai pemanggil', () => {
        render(
            <ul>
                <PatientFollowUpRow
                    testId="patient-follow-up-3"
                    followUp={patientFollowUp()}
                />
                <PatientFollowUpRow
                    testId="patient-follow-up-9"
                    followUp={patientFollowUp({
                        id: 9,
                        patient_name: 'Dodi Pemilik',
                        due_on: null,
                        note: null,
                        status: 'cancelled',
                        status_label: 'Dibatalkan',
                    })}
                />
            </ul>,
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
        expect(first.getByText('Terjadwal').getAttribute('data-tone')).toBe(
            'info',
        );
        expect(first.getByText('SA')).not.toBeNull();

        const second = within(row(9));
        expect(second.getByText('Dodi Pemilik')).not.toBeNull();
        expect(
            second.getByText('Tanggal kontrol belum ditentukan'),
        ).not.toBeNull();
        expect(second.getByText('Dibatalkan').getAttribute('data-tone')).toBe(
            'neutral',
        );

        expect(
            [...document.querySelectorAll('li')].map(
                (item) => item.dataset.test,
            ),
        ).toEqual(['patient-follow-up-3', 'patient-follow-up-9']);
        // Tidak ada route detail kontrol (D-189): baris bukan tautan.
        expect(document.querySelectorAll('a')).toHaveLength(0);
    });
});
