import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { patientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { PatientVisitFollowUps } from '@/components/visits-history/patient-visit-follow-ups';

afterEach(() => cleanup());

// Harapan: domains/06-clinical-records/ui.md §2.7 `patient/visits/show` (kontrol berikutnya), kontrak `follow_ups` (D-191 a, urutan D-189), baris
// `PatientFollowUpRow` D-190 (d), teks kosong D-192 (f).
describe('PatientVisitFollowUps (domains/06-clinical-records/ui.md §2.7, D-191, D-192)', () => {
    it('judul "Jadwal kontrol" + baris dalam urutan server', () => {
        render(
            <PatientVisitFollowUps
                followUps={[
                    patientFollowUp(),
                    patientFollowUp({ id: 9, due_on: null }),
                ]}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Jadwal kontrol' }),
        ).not.toBeNull();
        expect(
            [...document.querySelectorAll('li')].map(
                (item) => item.dataset.test,
            ),
        ).toEqual(['patient-visit-follow-up-3', 'patient-visit-follow-up-9']);
        expect(
            screen.getByText('Kontrol Selasa, 18 November 2036'),
        ).not.toBeNull();
    });

    it('kosong: "Belum ada jadwal kontrol untuk kunjungan ini."', () => {
        render(<PatientVisitFollowUps followUps={[]} />);

        expect(
            screen.getByText('Belum ada jadwal kontrol untuk kunjungan ini.'),
        ).not.toBeNull();
        expect(document.querySelector('ul')).toBeNull();
    });
});
