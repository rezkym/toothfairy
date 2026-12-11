import { cleanup, render, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { PatientInfoList } from '@/components/patients/patient-info-list';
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

// D-340 (menggantikan harapan kartu D-133 butir 10 / D-144): informasi pasien di panel kiri berupa dua blok label–nilai
// yang tidak bisa dilipat — "Identitas" (NIK, Tanggal lahir, Jenis kelamin) dan "Kontak & akun" (Nomor HP, Alamat, Akun
// keluarga). Format nilai tidak berubah dari kartu lama: HP berkelompok, tanggal lahir d MMM yyyy, kosong "—", pasien
// tanpa akun "Tanpa akun" (design/05-ux-writing.md §15.3).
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

function labelsIn(block: HTMLElement): (string | null)[] {
    return [...block.querySelectorAll('dt')].map((term) => term.textContent);
}

describe('PatientInfoList (D-344 butir 1, D-343)', () => {
    it('garis seksi ada di wadah grid (selebar kartu), berdampingan sampai <1280px lalu satu kolom; padding ada di tiap blok', () => {
        render(<PatientInfoList patient={SITI} />);

        const identity = byTest('patient-info-identity');
        const contact = byTest('patient-info-contact');
        const grid = identity.parentElement;

        expect([...(grid?.classList ?? [])]).toEqual(
            expect.arrayContaining([
                'grid',
                'md:grid-cols-2',
                'xl:grid-cols-1',
                'border-t',
            ]),
        );
        expect(grid?.className).not.toMatch(/(^|\s)lg:/);
        for (const block of [identity, contact]) {
            expect(block.className).toContain('p-4');
            expect(block.className).toContain('md:p-5');
        }
        // Garis per blok hanya saat bertumpuk (<768px dan ≥1280px); berdampingan garis milik wadah grid.
        expect(identity.className).not.toContain('border-t');
        expect(contact.className).toContain('border-t');
        expect(contact.className).toContain('md:border-t-0');
        expect(contact.className).toContain('xl:border-t');
    });
});

describe('PatientInfoList (D-340)', () => {
    it('dua blok berjudul h2: "Identitas" lalu "Kontak & akun", masing-masing daftar label–nilai (dl)', () => {
        render(<PatientInfoList patient={SITI} />);

        const identity = byTest('patient-info-identity');
        const contact = byTest('patient-info-contact');

        expect(
            within(identity).getByRole('heading', { level: 2 }).textContent,
        ).toBe('Identitas');
        expect(
            within(contact).getByRole('heading', { level: 2 }).textContent,
        ).toBe('Kontak & akun');
        expect(identity.querySelectorAll('dl')).toHaveLength(1);
        expect(contact.querySelectorAll('dl')).toHaveLength(1);
        expect(
            identity.compareDocumentPosition(contact) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('urutan label: Identitas = NIK, Tanggal lahir, Jenis kelamin; Kontak & akun = Nomor HP, Alamat, Akun keluarga', () => {
        render(<PatientInfoList patient={SITI} />);

        expect(labelsIn(byTest('patient-info-identity'))).toEqual([
            'NIK',
            'Tanggal lahir',
            'Jenis kelamin',
        ]);
        expect(labelsIn(byTest('patient-info-contact'))).toEqual([
            'Nomor HP',
            'Alamat',
            'Akun keluarga',
        ]);
    });

    it('nilai: HP berkelompok, NIK apa adanya, tanggal lahir d MMM yyyy, gender dari server, alamat, akun + hubungan + HP akun', () => {
        render(<PatientInfoList patient={SITI} />);

        const value = (key: string) =>
            byTest(`patient-info-value-${key}`).textContent;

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
        render(<PatientInfoList patient={KOSONG} />);

        for (const key of ['phone', 'nik', 'birth_date', 'gender', 'address']) {
            expect(byTest(`patient-info-value-${key}`).textContent).toBe('—');
        }

        expect(byTest('patient-info-value-account').textContent).toBe(
            'Tanpa akun',
        );
    });

    it('tidak bisa dilipat: tanpa tombol, tanpa aria-expanded, tanpa details', () => {
        const { container } = render(<PatientInfoList patient={SITI} />);

        expect(container.querySelector('button')).toBeNull();
        expect(container.querySelector('[aria-expanded]')).toBeNull();
        expect(container.querySelector('details')).toBeNull();
    });

    it('nilai berwarna teks utama 14px (bukan abu); label abu; teks panjang membungkus; HP akun tidak terpotong', () => {
        render(<PatientInfoList patient={SITI} />);

        const nik = byTest('patient-info-value-nik');

        for (const key of [
            'nik',
            'birth_date',
            'gender',
            'phone',
            'address',
            'account',
        ]) {
            const value = byTest(`patient-info-value-${key}`);
            expect(value.parentElement?.classList.contains('flex')).toBe(true);
            expect(
                value.previousElementSibling?.classList.contains('shrink-0'),
            ).toBe(true);
            expect(value.classList.contains('text-right')).toBe(true);
            expect(value.classList.contains('min-w-0')).toBe(true);
        }
        expect(nik.classList.contains('tabular-nums')).toBe(true);
        expect(
            byTest('patient-info-value-birth_date').classList.contains(
                'tabular-nums',
            ),
        ).toBe(true);
        expect(
            byTest('patient-info-value-phone').classList.contains(
                'whitespace-nowrap',
            ),
        ).toBe(true);

        expect(nik.tagName).toBe('DD');
        expect(nik.className).toContain('text-sm');
        expect(nik.className).toContain('text-foreground');
        expect(nik.className).not.toContain('text-muted-foreground');
        expect(nik.className).toContain('break-words');
        expect(
            byTest('patient-info-identity').querySelector('dt')?.className,
        ).toContain('text-muted-foreground');
        expect(
            byTest('patient-info-value-account').querySelector(
                '.whitespace-nowrap',
            )?.textContent,
        ).toBe('0813 9999 0000');
    });
});
