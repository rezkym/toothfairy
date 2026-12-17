import { cleanup, render, screen } from '@testing-library/react';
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
import { stubMatchMedia } from '@/hooks/stub-match-media';

vi.mock('@inertiajs/react', () => ({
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
