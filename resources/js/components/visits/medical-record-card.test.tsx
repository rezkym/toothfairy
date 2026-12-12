import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { MedicalRecordCard } from '@/components/visits/medical-record-card';
import { medicalRecordFields } from '@/components/visits/staff-visit-fixture';

// Harapan dari domains/06-clinical-records/ui.md §2.1 baris `staff/visits/show` (form field medis per kartu; tiap field berlabel "Terlihat
// pasien"/"Tersembunyi"; catatan internal berlatar `--muted` + label "Catatan internal — tidak pernah terlihat
// pasien"), design/04-components/01-buttons-forms.md §3 (label di atas field, galat di bawah field + aria-invalid/aria-describedby), design/04-components/02-cards-alerts-badges.md §1 (kartu
// dasar), domains/06-clinical-records/spec.md §6 (label dari server `fields[].label`) dan D-168 butir (c) (badge info/neutral + ikon; asisten teks
// hanya-baca, kosong "—"; tanpa placeholder).
afterEach(() => cleanup());

const fields = medicalRecordFields();
const field = (key: string) => fields.find((item) => item.key === key)!;

describe('MedicalRecordCard (domains/06-clinical-records/ui.md §2.1, D-168)', () => {
    it('dapat diubah: label server di atas textarea bernama key, nilai awal, tanpa placeholder', () => {
        render(
            <MedicalRecordCard
                field={field('complaint')}
                value="Gigi nyeri"
                editable
            />,
        );

        const textarea = screen.getByLabelText('Keluhan');

        expect(textarea.tagName).toBe('TEXTAREA');
        expect(textarea.getAttribute('name')).toBe('complaint');
        expect(textarea.id).toBe('complaint');
        expect((textarea as HTMLTextAreaElement).value).toBe('Gigi nyeri');
        expect(textarea.hasAttribute('placeholder')).toBe(false);
    });

    it('nilai null menjadi isian kosong saat dapat diubah', () => {
        render(
            <MedicalRecordCard
                field={field('findings')}
                value={null}
                editable
            />,
        );

        expect(
            (screen.getByLabelText('Hasil pemeriksaan') as HTMLTextAreaElement)
                .value,
        ).toBe('');
    });

    it('badge "Tersembunyi" (neutral) atau "Terlihat pasien" (info) sesuai is_visible_to_patient', () => {
        const { unmount } = render(
            <MedicalRecordCard
                field={field('diagnosis')}
                value={null}
                editable
            />,
        );
        const hidden = document.querySelector(
            '[data-test="visibility-badge-diagnosis"]',
        );

        expect(hidden?.textContent).toBe('Tersembunyi');
        expect(hidden?.getAttribute('data-tone')).toBe('neutral');
        expect(hidden?.querySelector('svg')).not.toBeNull();
        unmount();

        render(
            <MedicalRecordCard
                field={field('summary')}
                value={null}
                editable
            />,
        );
        const visible = document.querySelector(
            '[data-test="visibility-badge-summary"]',
        );

        expect(visible?.textContent).toBe('Terlihat pasien');
        expect(visible?.getAttribute('data-tone')).toBe('info');
        expect(visible?.querySelector('svg')).not.toBeNull();
    });

    it('catatan internal: kartu bg-muted, label "<label> — tidak pernah terlihat pasien", tanpa badge', () => {
        render(
            <MedicalRecordCard
                field={field('internal_note')}
                value="Privat"
                editable
            />,
        );

        const card = document.querySelector(
            '[data-test="medical-record-internal_note"]',
        );

        expect(card?.className).toContain('bg-muted');
        expect(card?.className).not.toContain('bg-card');
        expect(
            screen.getByLabelText(
                'Catatan internal — tidak pernah terlihat pasien',
            ).tagName,
        ).toBe('TEXTAREA');
        expect(card?.querySelector('[data-slot="badge"]')).toBeNull();
    });

    it('kartu biasa: kartu dasar putih berborder', () => {
        render(
            <MedicalRecordCard
                field={field('complaint')}
                value={null}
                editable
            />,
        );

        const card = document.querySelector(
            '[data-test="medical-record-complaint"]',
        );

        expect(card?.getAttribute('data-slot')).toBe('card');
    });

    it('galat: pesan di bawah field, aria-invalid dan aria-describedby', () => {
        render(
            <MedicalRecordCard
                field={field('complaint')}
                value={null}
                editable
                error="Keluhan harus berupa teks."
            />,
        );

        const textarea = screen.getByLabelText('Keluhan');

        expect(textarea.getAttribute('aria-invalid')).toBe('true');
        expect(textarea.getAttribute('aria-describedby')).toBe(
            'complaint-error',
        );
        expect(document.getElementById('complaint-error')?.textContent).toBe(
            'Keluhan harus berupa teks.',
        );
    });

    it('hanya-baca: teks tanpa textarea, kosong "—", baris baru dipertahankan', () => {
        const { unmount } = render(
            <MedicalRecordCard
                field={field('complaint')}
                value={'Baris 1\nBaris 2'}
            />,
        );

        expect(screen.queryByRole('textbox')).toBeNull();

        const value = document.querySelector(
            '[data-test="medical-record-value-complaint"]',
        );

        expect(value?.textContent).toBe('Baris 1\nBaris 2');
        expect(value?.className).toContain('whitespace-pre-wrap');
        expect(screen.getByRole('heading', { level: 3 }).textContent).toBe(
            'Keluhan',
        );
        unmount();

        render(<MedicalRecordCard field={field('findings')} value={null} />);
        expect(
            document.querySelector(
                '[data-test="medical-record-value-findings"]',
            )?.textContent,
        ).toBe('—');
    });
});
