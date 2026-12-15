import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { WizardRecordField } from '@/components/assistant-calendar/panels/wizard-record-field';

afterEach(cleanup);

function renderField(error: string | undefined, mode: 'request' | 'direct') {
    return render(
        <WizardRecordField
            id="anamnesis"
            label="Anamnesis"
            mode={mode}
            value="isi"
            isChanged={false}
            error={error}
            onChange={() => {}}
        />,
    );
}

// design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan tidak hilang saat galat.
describe('WizardRecordField aria-describedby', () => {
    it('mode permintaan tanpa galat: hanya bantuan', () => {
        renderField(undefined, 'request');

        expect(
            screen.getByLabelText('Anamnesis').getAttribute('aria-describedby'),
        ).toBe('anamnesis-help');
    });

    it('mode permintaan dengan galat: galat lalu bantuan, bantuan tetap di DOM', () => {
        renderField('Catatan terlalu panjang.', 'request');

        const field = screen.getByLabelText('Anamnesis');

        expect(field.getAttribute('aria-describedby')).toBe(
            'anamnesis-error anamnesis-help',
        );
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('anamnesis-help')).not.toBeNull();
    });

    it('mode langsung (tanpa bantuan): tanpa galat tanpa atribut, dengan galat hanya galat', () => {
        const { unmount } = renderField(undefined, 'direct');

        expect(
            screen.getByLabelText('Anamnesis').hasAttribute('aria-describedby'),
        ).toBe(false);
        unmount();

        renderField('Catatan terlalu panjang.', 'direct');

        expect(
            screen.getByLabelText('Anamnesis').getAttribute('aria-describedby'),
        ).toBe('anamnesis-error');
    });
});
