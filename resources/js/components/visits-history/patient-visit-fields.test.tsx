import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { PatientVisitFields } from '@/components/visits-history/patient-visit-fields';

afterEach(() => cleanup());

// Harapan: design/06 §3 `patient/visits/show` (kartu per field yang ditandai terlihat pasien; field tersembunyi tidak disebut
// sama sekali), glossary §7 (label + urutan dari server), design/07 §6 (`internal_note` tidak pernah dirender), D-192 (d).
describe('PatientVisitFields (design/06 §3, glossary §7, D-192 d)', () => {
    it('satu kartu per field dari server, judul = label, isi utuh; nilai kosong "—"; tidak ada field lain', () => {
        render(
            <PatientVisitFields
                fields={[
                    {
                        key: 'summary',
                        label: 'Ringkasan pemeriksaan',
                        value: 'Baris satu\nBaris dua',
                    },
                    {
                        key: 'recommendation',
                        label: 'Rekomendasi perawatan',
                        value: null,
                    },
                ]}
            />,
        );

        const cards = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test^="patient-visit-field-"]',
            ),
        ];
        expect(cards.map((card) => card.dataset.test)).toEqual([
            'patient-visit-field-summary',
            'patient-visit-field-recommendation',
        ]);
        expect(
            screen.getByRole('heading', { name: 'Ringkasan pemeriksaan' }),
        ).not.toBeNull();
        expect(cards[0].textContent).toContain('Baris satu\nBaris dua');
        expect(cards[1].textContent).toContain('—');
        for (const hidden of [
            'Keluhan',
            'Diagnosis',
            'Catatan internal',
            'Tersembunyi',
        ]) {
            expect(screen.queryByText(hidden, { exact: false })).toBeNull();
        }
    });

    it('tanpa field terlihat: tidak merender apa pun (tidak menyebut field tersembunyi)', () => {
        const { container } = render(<PatientVisitFields fields={[]} />);

        expect(container.innerHTML).toBe('');
    });
});
