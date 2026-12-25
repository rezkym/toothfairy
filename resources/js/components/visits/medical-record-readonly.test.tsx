import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { MedicalRecordReadonly } from '@/components/visits/medical-record-readonly';
import {
    medicalRecordFields,
    staffMedicalRecord,
} from '@/test-support/visits/staff-visit-fixture';

// Harapan dari D-167 (asisten dalam scope membaca semua field termasuk internal_note, tidak boleh mengedit) dan D-168
// butir (c) (teks hanya-baca, kosong "—", tanpa "Simpan"; "Ajukan perubahan" = MT-T6.4-02).
afterEach(() => cleanup());

describe('MedicalRecordReadonly (D-167, D-168)', () => {
    it('satu kartu per field urut fields, tanpa textarea dan tanpa tombol', () => {
        render(
            <MedicalRecordReadonly
                fields={medicalRecordFields()}
                medicalRecord={staffMedicalRecord()}
            />,
        );

        const keys = [
            ...document.querySelectorAll(
                '[data-test^="medical-record-value-"]',
            ),
        ].map((node) =>
            node
                .getAttribute('data-test')!
                .replace('medical-record-value-', ''),
        );

        expect(keys).toEqual([
            'complaint',
            'findings',
            'diagnosis',
            'treatment',
            'medication',
            'summary',
            'recommendation',
            'internal_note',
        ]);
        expect(document.querySelector('textarea')).toBeNull();
        expect(document.querySelector('button')).toBeNull();
        expect(
            document.querySelector(
                '[data-test="medical-record-value-internal_note"]',
            )?.textContent,
        ).toBe('Catatan privat fiktif');
    });

    it('D-1032: kartu Tindakan memuat nama pilihan lalu catatannya', () => {
        render(
            <MedicalRecordReadonly
                fields={medicalRecordFields()}
                medicalRecord={staffMedicalRecord({
                    treatment: 'gigi 16',
                    treatment_choices: [{ id: 7, name: 'Tambal gigi' }],
                })}
            />,
        );

        expect(
            document.querySelector(
                '[data-test="medical-record-value-treatment"]',
            )?.textContent,
        ).toBe('Tambal gigigigi 16');
    });
});
