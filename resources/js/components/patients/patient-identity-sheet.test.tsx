import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { PatientIdentitySheet } from '@/components/patients/patient-identity-sheet';
import type { StaffPatient } from '@/components/patients/patient-options';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

vi.mock('@inertiajs/react', () => ({
    // Zona klinik untuk "hari ini" di isian Tanggal lahir (PK-65b).
    usePage: () => ({ props: { clinicTimezone: 'Asia/Makassar' } }),
    Form: function FakeForm({
        children,
    }: {
        children: (state: object) => ReactNode;
    }) {
        return (
            <form>
                {children({
                    processing: false,
                    errors: {},
                    clearErrors: () => {},
                })}
            </form>
        );
    },
}));

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
    // 2026-12-17 20:00 UTC = Jumat 18 Desember 2026 04.00 WITA.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T20:00:00Z'));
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
    vi.useRealTimers();
    cleanup();
    vi.unstubAllGlobals();
});

const base: StaffPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2036-00007',
    phone: '6281211112222',
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Ibu Siti',
    account_phone: '6281399990000',
    nik: null,
    birth_date: null,
    gender: null,
    gender_label: null,
    address: null,
};

function renderSheet(patient: StaffPatient): void {
    render(
        <PatientIdentitySheet
            patient={patient}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            genders={[{ value: 'male', label: 'Laki-laki' }]}
        />,
    );
}

// Harapan dari domains/01-auth-account/ui.md §3 (Ubah identitas petugas), D-659, D-667.
describe('PatientIdentitySheet — Nomor HP anggota (PK-21)', () => {
    it('W3: anggota keluarga punya isian Nomor HP (opsional) berisi nomor lokal berkelompok dan petunjuk persis', () => {
        renderSheet(base);

        expect(
            (screen.getByLabelText('Nomor HP (opsional)') as HTMLInputElement)
                .value,
        ).toBe('0812 1111 2222');
        expect(document.getElementById('phone-help')!.textContent).toBe(
            'Tidak dipakai untuk masuk ke akun. Contoh: 0812 3456 7890',
        );
    });

    it.each([
        ['Diri sendiri', { relationship_to_account: 'self' }],
        [
            'pasien tanpa akun',
            {
                account_user_id: null,
                relationship_to_account: null,
                account_name: null,
                account_phone: null,
            },
        ],
    ])('W3, D-667: %s tidak punya isian Nomor HP', (_name, override) => {
        renderSheet({ ...base, ...override });

        expect(screen.queryByLabelText('Nomor HP (opsional)')).toBeNull();
        expect(document.getElementById('phone-help')).toBeNull();
        expect(screen.getByLabelText('NIK (opsional)')).toBeTruthy();
    });
});

// PK-65b, D-765: sheet "Ubah identitas" petugas memakai isian tanggal berkalender yang sama dengan sheet akun pasien.
describe('PatientIdentitySheet — isian Tanggal lahir berkalender (PK-65b)', () => {
    it('pasien tanpa tanggal lahir: tombol "Pilih tanggal" ber-id birth_date, isian tersembunyi birth_date kosong, tanpa input date asli', () => {
        renderSheet(base);

        const button = document.getElementById('birth_date')!;
        expect(button.tagName).toBe('BUTTON');
        expect(button.textContent).toBe('Pilih tanggal');
        expect(
            document.querySelector('label[for="birth_date"]')?.textContent,
        ).toBe('Tanggal lahir (opsional)');
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(
            document.querySelector<HTMLInputElement>(
                'input[name="birth_date"]',
            )!.value,
        ).toBe('');
    });

    it('nilai tersimpan tampil "d MMM yyyy" dan terkirim Y-m-d; memilih tahun 1958 lewat dropdown mengganti nilai', () => {
        renderSheet({ ...base, birth_date: '1990-01-02' });

        const button = document.getElementById('birth_date')!;
        expect(button.textContent).toBe('2 Jan 1990');

        fireEvent.click(button);
        fireEvent.change(
            screen.getByRole('combobox', { name: 'Pilih tahun' }),
            { target: { value: '1958' } },
        );
        fireEvent.change(
            screen.getByRole('combobox', { name: 'Pilih bulan' }),
            { target: { value: '11' } },
        );
        fireEvent.click(
            screen.getAllByRole('button', {
                name: /(^|, )14 Desember 1958(,|$)/,
            })[0],
        );

        expect(
            document.querySelector<HTMLInputElement>(
                'input[name="birth_date"]',
            )!.value,
        ).toBe('1958-12-14');
        expect(button.textContent).toBe('14 Des 1958');
    });
});
