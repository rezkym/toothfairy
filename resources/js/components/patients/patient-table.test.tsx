import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { PatientTable } from '@/components/patients/patient-table';
import type { StaffPatientListItem } from '@/components/patients/patient-options';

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

afterEach(cleanup);

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

// design/06 §4 baris `staff/patients/index` (tabel: nama + No. RM, akun), design/04 §7.1 (nilai kosong "—"), design/07 §3
// (HP dikelompokkan), kontrak `StaffPatientListResource` D-132 (03-system-design §2.2), teks D-133 butir 6/7.
const SITI: StaffPatientListItem = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Budi Pemilik Akun',
    account_phone: '6281399990000',
    can_view_detail: true,
    last_visit: {
        started_at: '2026-11-10T02:00:00.000Z',
        timezone: 'Asia/Makassar',
    },
};

const ASING: StaffPatientListItem = {
    id: 9,
    name: 'Pasien Praktik Asing',
    medical_record_number: 'RM-2026-00099',
    phone: null,
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
    can_view_detail: false,
    last_visit: null,
};

describe('PatientTable (D-133 butir 6/7)', () => {
    it('kolom Pasien, Nomor HP, Akun dan aksi; sel berisi nama + No. RM, HP berkelompok, akun + hubungan + HP akun', () => {
        render(<PatientTable patients={[SITI]} showLastVisit />);

        const headers = screen
            .getAllByRole('columnheader')
            .map((header) => header.textContent);

        expect(headers).toEqual([
            'Pasien',
            'Nomor HP',
            'Akun',
            'Kunjungan terakhir',
            'Aksi',
        ]);

        const row = byTest('patient-7');

        expect(within(row).getByText('Siti Aminah')).not.toBeNull();
        expect(within(row).getByText('RM-2026-00012')).not.toBeNull();
        expect(within(row).getByText('0812 3456 7890')).not.toBeNull();
        expect(
            within(row).getByText('Budi Pemilik Akun (Anak)'),
        ).not.toBeNull();
        expect(within(row).getByText('0813 9999 0000')).not.toBeNull();
    });

    it('D-255, design/06 §4: kolom Kunjungan terakhir berisi tanggal lengkap zona cabang, "—" bila belum ada atau di luar scope', () => {
        render(<PatientTable patients={[SITI, ASING]} showLastVisit />);

        expect(
            within(byTest('patient-7')).getByText(/10 November 2026/),
        ).not.toBeNull();
        expect(
            within(byTest('patient-9')).getAllByText('—').length,
        ).toBeGreaterThanOrEqual(2);
    });

    it('jawaban Q2: tanpa hak baca klinis kolom Kunjungan terakhir tidak dirender', () => {
        render(<PatientTable patients={[SITI]} showLastVisit={false} />);

        expect(screen.queryByText('Kunjungan terakhir')).toBeNull();
        expect(screen.queryByText(/10 November 2026/)).toBeNull();
    });

    it('D-255: memakai komponen tabel bersama (ui/table), tanpa salinan kelas tabel', () => {
        render(<PatientTable patients={[SITI]} showLastVisit />);

        expect(byTest('patient-table').getAttribute('data-slot')).toBe('table');
        expect(byTest('patient-7').getAttribute('data-slot')).toBe('table-row');
    });

    it('can_view_detail=true: nama menjadi tautan ke staff.patients.show dan ada tombol "Lihat {nama}"', () => {
        render(<PatientTable patients={[SITI]} showLastVisit />);

        const name = byTest('patient-name-link-7');
        const view = screen.getByRole('link', { name: 'Lihat Siti Aminah' });

        expect(name.getAttribute('href')).toBe('/staff/patients/7');
        expect(view.getAttribute('href')).toBe('/staff/patients/7');
        expect(view.getAttribute('data-test')).toBe('view-patient-7');
        expect(screen.queryByText('Detail tidak tersedia')).toBeNull();
    });

    it('can_view_detail=false: tanpa tautan atau tombol, sel aksi "Detail tidak tersedia"', () => {
        render(<PatientTable patients={[ASING]} showLastVisit />);

        const row = byTest('patient-9');

        expect(within(row).queryAllByRole('link')).toHaveLength(0);
        expect(within(row).queryAllByRole('button')).toHaveLength(0);
        expect(within(row).getByText('Pasien Praktik Asing')).not.toBeNull();
        expect(within(row).getByText('Detail tidak tersedia')).not.toBeNull();
    });

    it('tanpa HP pasien → "—"; tanpa akun → "Tanpa akun" (design/04 §7.1 nilai kosong "—")', () => {
        render(<PatientTable patients={[ASING]} showLastVisit={false} />);

        const row = byTest('patient-9');

        expect(within(row).getByText('—')).not.toBeNull();
        expect(within(row).getByText('Tanpa akun')).not.toBeNull();
    });
});
