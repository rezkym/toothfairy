import { cleanup, render, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { PatientInfoCards } from '@/components/patients/patient-info-cards';
import type { StaffPatient } from '@/components/patients/patient-options';

afterEach(cleanup);

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

// design/06 §4 baris `staff/patients/show` (tab Ringkasan = kartu info identitas 2 kolom; kosong = "—"), design/04 §3
// (kartu info: judul 16px/600 + deskripsi 14px abu), design/07 §3 (tanggal ringkas, HP berkelompok), kontrak
// `StaffPatientResource` D-132, teks D-133 butir 10 (koreksi orchestrator: warna/ukuran nilai persis design/04 §3).
const SITI: StaffPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2036-00001',
    phone: '6281234567890',
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Budi Pemilik Akun',
    account_phone: '6281399990000',
    nik: '1234567890123456',
    birth_date: '1990-01-02',
    gender: 'female',
    gender_label: 'Perempuan',
    address: 'Jalan Fiktif 1',
};

const KOSONG: StaffPatient = {
    ...SITI,
    phone: null,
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

describe('PatientInfoCards (D-133 butir 10)', () => {
    it('enam kartu berurutan: Nomor HP, NIK, Tanggal lahir, Jenis kelamin, Alamat, Akun keluarga', () => {
        render(<PatientInfoCards patient={SITI} />);

        const titles = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test^="patient-info-"]:not([data-test^="patient-info-value-"])',
            ),
        ].map((card) => card.querySelector('h3')?.textContent);

        expect(titles).toEqual([
            'Nomor HP',
            'NIK',
            'Tanggal lahir',
            'Jenis kelamin',
            'Alamat',
            'Akun keluarga',
        ]);
    });

    it('nilai: HP berkelompok, NIK apa adanya, tanggal lahir d MMM yyyy, gender dari server, alamat, akun + hubungan + HP akun', () => {
        render(<PatientInfoCards patient={SITI} />);

        const value = (key: string) =>
            within(byTest(`patient-info-${key}`)).getByText(
                (_, element) =>
                    element?.getAttribute('data-test') ===
                    `patient-info-value-${key}`,
            ).textContent;

        expect(value('phone')).toBe('0812 3456 7890');
        expect(value('nik')).toBe('1234567890123456');
        expect(value('birth_date')).toBe('2 Jan 1990');
        expect(value('gender')).toBe('Perempuan');
        expect(value('address')).toBe('Jalan Fiktif 1');
        expect(value('account')).toBe(
            'Budi Pemilik Akun (Anak) · 0813 9999 0000',
        );
    });

    it('nilai kosong = "—" dan pasien tanpa akun = "Tanpa akun"', () => {
        render(<PatientInfoCards patient={KOSONG} />);

        for (const key of ['phone', 'nik', 'birth_date', 'gender', 'address']) {
            expect(byTest(`patient-info-value-${key}`).textContent).toBe('—');
        }

        expect(byTest('patient-info-value-account').textContent).toBe(
            'Tanpa akun',
        );
    });

    it('varian kartu data: nilai 14px berwarna teks utama (bukan abu), judul 16px/600 [keputusan USER 11 Nov 2026, D-144]', () => {
        render(<PatientInfoCards patient={SITI} />);

        const card = byTest('patient-info-nik');

        expect(card.querySelector('h3')?.className).toContain('font-semibold');
        expect(byTest('patient-info-value-nik').className).toContain(
            'text-foreground',
        );
        expect(byTest('patient-info-value-nik').className).not.toContain(
            'text-muted-foreground',
        );
        expect(byTest('patient-info-value-nik').className).toContain('text-sm');
    });
});
